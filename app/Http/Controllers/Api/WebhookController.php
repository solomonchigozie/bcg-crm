<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Webhook;
use App\Models\WebhookLog;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class WebhookController extends Controller
{
    public function receive(
        Request $request,
        string $token,
        OrderService $orderService,
    ): JsonResponse {
        $webhook = Webhook::query()
            ->where('token', $token)
            ->where('is_active', true)
            ->first();

        if (! $webhook) {
            return response()->json([
                'success' => false,
                'message' => 'Webhook not found or inactive.',
            ], 404);
        }

        if (strlen($request->getContent()) > 1024 * 1024) {
            return response()->json([
                'success' => false,
                'message' => 'Request is too large.',
            ], 413);
        }

        $payload = $this->normalizePayload($request, $webhook);

        $validator = Validator::make($payload, [
            'offer_id' => ['required', 'integer', 'exists:offers,id'],
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.phone' => ['required', 'string', 'min:10', 'max:20'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'customer.address' => ['required', 'string', 'max:2000'],
            'customer.city' => ['nullable', 'string', 'max:255'],
            'customer.state' => ['required', 'string', 'max:255'],
            'customer.landmark' => ['nullable', 'string', 'max:500'],
            'source' => ['nullable', 'string', 'max:100'],
            'utm_source' => ['nullable', 'string', 'max:255'],
            'utm_medium' => ['nullable', 'string', 'max:255'],
            'utm_campaign' => ['nullable', 'string', 'max:255'],
            'utm_content' => ['nullable', 'string', 'max:255'],
            'utm_term' => ['nullable', 'string', 'max:255'],
            'fbclid' => ['nullable', 'string', 'max:500'],
            'landing_page_url' => ['nullable', 'url', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'whatsapp_number' => ['nullable', 'string', 'max:50'],
            'other_notes' => ['nullable', 'string', 'max:5000'],
            'external_id' => ['nullable', 'string', 'max:200'],
        ]);

        if ($validator->fails()) {
            $this->logRequest(
                $webhook,
                $payload,
                'failed',
                422,
                'Payload validation failed.',
            );

            return response()->json([
                'success' => false,
                'message' => 'Please check the submitted form fields.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        /*
         * Idempotency is optional for simple Elementor forms.
         * If the sender supplies a stable key, repeated requests
         * with that key return the existing order.
         */
        $clientKey = $request->header('Idempotency-Key')
            ?? ($data['external_id'] ?? null);

        if (is_string($clientKey) && trim($clientKey) !== '') {
            $idempotencyKey = 'webhook-' . $webhook->id . '-'
                . hash('sha256', trim($clientKey));

            $existingOrder = Order::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingOrder) {
                $this->logRequest(
                    $webhook,
                    $payload,
                    'duplicate',
                    200,
                    null,
                    $existingOrder->id,
                    $clientKey,
                );

                return response()->json([
                    'success' => true,
                    'message' => 'This order was already received.',
                    'data' => [
                        'order_id' => $existingOrder->id,
                        'order_number' => $existingOrder->order_number,
                    ],
                ], 200);
            }

            $data['idempotency_key'] = $idempotencyKey;
        }

        $data['source'] = $data['source']
            ?? $webhook->provider
            ?? $webhook->name;

        try {
            $order = $orderService->create($data);

            // Elementor expects a successful 200 response.
            $this->logRequest(
                $webhook,
                $payload,
                'processed',
                200,
                null,
                $order->id,
                $clientKey,
            );

            $webhook->update([
                'last_received_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Order received successfully.',
                'data' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'total_amount' => $order->total_amount,
                ],
            ], 200);
        } catch (ValidationException $exception) {
            $this->logRequest(
                $webhook,
                $payload,
                'failed',
                422,
                'Order validation failed.',
            );

            return response()->json([
                'success' => false,
                'message' => 'Order could not be created.',
                'errors' => $exception->errors(),
            ], 422);
        } catch (Throwable $exception) {
            report($exception);

            $this->logRequest(
                $webhook,
                $payload,
                'failed',
                500,
                'Unexpected error while processing the order.',
            );

            return response()->json([
                'success' => false,
                'message' => 'Unable to process the order.',
            ], 500);
        }
    }

    private function normalizePayload(
        Request $request,
        Webhook $webhook,
    ): array {
        $incoming = $request->all();
        $payload = $incoming;

        // Elementor may send ordinary key/value fields or a collection of field objects.
        $fields = $incoming['fields'] ?? $incoming;
        $flat = [];

        if (is_array($fields)) {
            foreach ($fields as $key => $field) {
                if (is_array($field) && array_key_exists('value', $field)) {
                    $fieldId = $field['id'] ?? $key;
                    $flat[(string) $fieldId] = $field['value'];
                } else {
                    $flat[(string) $key] = $field;
                }
            }
        }

        // Build a case-insensitive lookup, so "Package", "package", etc. work alike.
        $flatLower = [];
        foreach ($flat as $key => $value) {
            $flatLower[mb_strtolower((string) $key)] = $value;
        }

        // Built-in aliases: these work even when no mappings are configured in the UI.
        $defaults = [
            'customer.name' => [
                'name', 'full_name', 'customer_name', 'enter_your_full_name','Enter_Your_Name',
            ],
            'customer.phone' => [
                'phone', 'phone_number', 'customer_phone', 'mobile', 'mobile_number','Enter_Your_Phone_Number','Enter_Your_Mobile_Number','Enter_Your_Phone','Enter_Your_Mobile',
            ],
            'customer.email' => ['email', 'customer_email'],
            'customer.address' => ['address', 'delivery_address','Delivery_Address_(Street,_bus_stop,_local_govt)'],
            'customer.city' => ['city', 'customer_city'],
            'customer.state' => ['state', 'customer_state','choose_your_state'],
            'customer.landmark' => ['landmark'],
            // Elementor's Package field can supply either an offer ID or an offer label.
            'offer_id' => [
                'offer_id', 'package','packages', 'offer', 'offer_name', 'selected_package',
                'product_package','select_your_package','<b>Select_Your_Package</b>','Select_Your_Package',
            ],
            'whatsapp_number' => [
                'whatsapp_number', 'whatsapp_phone_number', 'whatsapp_phone','Enter_Your_Whatsapp_Number','Enter_Your_Whatsapp_Phone_Number','Enter_Your_Whatsapp_Phone',
            ],
            'landing_page_url' => ['landing_page_url', 'page_url'],
            'external_id' => ['external_id', 'submission_id'],
        ];

        foreach ($defaults as $target => $sources) {
            // Preserve a value already supplied in the canonical CRM structure.
            if (! $this->isBlank(data_get($payload, $target))) {
                continue;
            }

            foreach ($sources as $source) {
                $value = $this->incomingValue($incoming, $flat, $flatLower, $source);

                if (! $this->isBlank($value)) {
                    data_set($payload, $target, $value);
                    break;
                }
            }
        }

        // Optional per-webhook mappings: target CRM field => incoming Elementor field ID/name.
        // These are applied after defaults, so configured mappings can override them.
        foreach (($webhook->field_mapping ?? []) as $target => $source) {
            if (! is_string($target) || ! is_string($source)) {
                continue;
            }

            $value = $this->incomingValue($incoming, $flat, $flatLower, $source);

            if ($value !== null) {
                data_set($payload, $target, $value);
            }
        }

        // If the Package field contains a human-readable label, resolve it safely.
        $offerValue = data_get($payload, 'offer_id');
        if (! $this->isBlank($offerValue) && ! is_numeric($offerValue)) {
            $resolvedOfferId = $this->resolveOfferLabel($offerValue, $webhook);

            if ($resolvedOfferId !== null) {
                $payload['offer_id'] = $resolvedOfferId;
            }
            // If unresolved, leave it unchanged so validation returns a 422.
            // Never guess an offer or silently substitute the default for an unknown label.
        }

        // A configured default offer is used only when no offer/package was submitted.
        if ($this->isBlank(data_get($payload, 'offer_id'))) {
            $payload['offer_id'] = data_get(
                $webhook->settings ?? [],
                'default_offer_id',
            );
        }

        return $payload;
    }

    private function incomingValue(
        array $incoming,
        array $flat,
        array $flatLower,
        string $source,
    ): mixed {
        if (array_key_exists($source, $flat)) {
            return $flat[$source];
        }

        $lowerSource = mb_strtolower($source);
        if (array_key_exists($lowerSource, $flatLower)) {
            return $flatLower[$lowerSource];
        }

        return data_get($incoming, $source);
    }

    private function resolveOfferLabel(mixed $value, Webhook $webhook): ?int
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $incomingLabel = $this->normalizeLabel((string) $value);
        if ($incomingLabel === '') {
            return null;
        }

        // First check the optional explicit label-to-offer mappings configured in the UI.
        $offerMappings = data_get($webhook->settings ?? [], 'offer_mapping', []);

        if (is_array($offerMappings)) {
            foreach ($offerMappings as $key => $mapping) {
                if (is_array($mapping)) {
                    $mappedLabel = $mapping['incoming_value'] ?? null;
                    $mappedOfferId = $mapping['offer_id'] ?? null;
                } else {
                    // Also support older settings stored as label => offer_id.
                    $mappedLabel = is_string($key) ? $key : null;
                    $mappedOfferId = $mapping;
                }

                if (
                    is_string($mappedLabel)
                    && $this->normalizeLabel($mappedLabel) === $incomingLabel
                    && is_numeric($mappedOfferId)
                    && Offer::query()->whereKey((int) $mappedOfferId)->exists()
                ) {
                    return (int) $mappedOfferId;
                }
            }
        }

        // No UI mapping is required when the submitted label exactly matches an offer label.
        // Check common naming columns without assuming every installation uses all of them.
        foreach (Offer::query()->get() as $offer) {
            foreach (['name', 'title', 'label', 'offer_name', 'package_name'] as $column) {
                $candidate = $offer->getAttribute($column);

                if (
                    is_string($candidate)
                    && $this->normalizeLabel($candidate) === $incomingLabel
                ) {
                    return (int) $offer->getKey();
                }
            }
        }

        return null;
    }

    private function normalizeLabel(string $value): string
    {
        $value = str_replace("\xc2\xa0", ' ', $value);

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? $value));
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function logRequest(
        Webhook $webhook,
        array $payload,
        string $status,
        int $responseCode,
        ?string $error = null,
        ?int $orderId = null,
        ?string $externalId = null,
    ): void {
        WebhookLog::create([
            'webhook_id' => $webhook->id,
            'event' => 'order.created',
            'status' => $status,
            'external_id' => $externalId
                ?? (isset($payload['external_id'])
                    ? (string) $payload['external_id']
                    : null),
            'order_id' => $orderId,
            'request_headers' => [
                'content_type' => request()->header('Content-Type'),
            ],
            'payload' => $payload,
            'response_code' => $responseCode,
            'error_message' => $error,
            'processed_at' => now(),
        ]);
    }
}
