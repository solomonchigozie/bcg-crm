<?php

namespace Database\Seeders;

use App\Models\FinanceCategory;
use Illuminate\Database\Seeder;

class FinanceCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            // Expense Categories
            [
                'name' => 'Marketing',
                'type' => 'expense',
                'description' => 'Facebook, Instagram, Google and other advertising expenses.',
                'is_active' => true,
            ],
            [
                'name' => 'Delivery',
                'type' => 'expense',
                'description' => 'Delivery agent and logistics expenses.',
                'is_active' => true,
            ],
            [
                'name' => 'Packaging',
                'type' => 'expense',
                'description' => 'Packaging materials and related expenses.',
                'is_active' => true,
            ],
            [
                'name' => 'Office',
                'type' => 'expense',
                'description' => 'Office and administrative expenses.',
                'is_active' => true,
            ],
            [
                'name' => 'Staff',
                'type' => 'expense',
                'description' => 'Staff-related expenses.',
                'is_active' => true,
            ],
            [
                'name' => 'Internet & Communications',
                'type' => 'expense',
                'description' => 'Internet, phone and communication expenses.',
                'is_active' => true,
            ],
            [
                'name' => 'Software & Subscriptions',
                'type' => 'expense',
                'description' => 'Software, hosting and online subscriptions.',
                'is_active' => true,
            ],
            [
                'name' => 'Other Expense',
                'type' => 'expense',
                'description' => 'Other business expenses.',
                'is_active' => true,
            ],

            // Income Categories
            [
                'name' => 'Consulting',
                'type' => 'income',
                'description' => 'Consulting income.',
                'is_active' => true,
            ],
            [
                'name' => 'Software Development',
                'type' => 'income',
                'description' => 'Software development income.',
                'is_active' => true,
            ],
            [
                'name' => 'Other Income',
                'type' => 'income',
                'description' => 'Income from other sources.',
                'is_active' => true,
            ],
        ];

        foreach ($categories as $category) {
            FinanceCategory::updateOrCreate(
                [
                    'name' => $category['name'],
                    'type' => $category['type'],
                ],
                $category
            );
        }
    }
}