<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Product;
use App\Models\InventoryStock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $office = Location::firstOrCreate(
            [
                'code' => 'MAIN-OFFICE',
            ],
            [
                'name' => 'Main Office',
                'type' => 'office',
                'country' => 'Nigeria',
                'is_active' => true,
            ]
        );

        Product::query()->each(function (Product $product) use ($office) {
            InventoryStock::firstOrCreate(
                [
                    'location_id' => $office->id,
                    'product_id' => $product->id,
                ],
                [
                    'quantity' => $product->stock_quantity,
                    'reserved_quantity' => 0,
                ]
            );
        });
    }
}