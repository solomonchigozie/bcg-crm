<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'offer_id' => [
                'required',
                'integer',
                'exists:offers,id',
            ],

            'customer' => [
                'required',
                'array',
            ],

            'customer.name' => [
                'required',
                'string',
                'max:255',
            ],

            'customer.phone' => [
                'required',
                'string',
                'min:10',
                'max:20',
            ],

            'customer.email' => [
                'nullable',
                'email',
                'max:255',
            ],

            'customer.address' => [
                'required',
                'string',
                'max:2000',
            ],

            'customer.city' => [
                'required',
                'string',
                'max:255',
            ],

            'customer.state' => [
                'required',
                'string',
                'max:255',
            ],

            'customer.landmark' => [
                'nullable',
                'string',
                'max:500',
            ],

            'source' => [
                'nullable',
                'string',
                'max:100',
            ],

            'utm_source' => [
                'nullable',
                'string',
                'max:255',
            ],

            'utm_medium' => [
                'nullable',
                'string',
                'max:255',
            ],

            'utm_campaign' => [
                'nullable',
                'string',
                'max:255',
            ],

            'utm_content' => [
                'nullable',
                'string',
                'max:255',
            ],

            'utm_term' => [
                'nullable',
                'string',
                'max:255',
            ],

            'fbclid' => [
                'nullable',
                'string',
                'max:500',
            ],

            'landing_page_url' => [
                'nullable',
                'url',
                'max:2000',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'idempotency_key' => [
                'nullable',
                'string',
                'max:255',
            ],
            'whatsapp_number' => ['nullable', 'string', 'max:50'],
            'other_notes' => ['nullable', 'string'],
        ];
    }
}
