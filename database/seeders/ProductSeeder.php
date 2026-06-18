<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Заполняем каталог фиксированными остатками.
     *
     * updateOrCreate по sku — сидер идемпотентный, можно спокойно гонять при
     * каждом старте контейнера, дублей не будет.
     */
    public function run(): void
    {
        $products = [
            ['sku' => 'SKU-KEYBOARD', 'name' => 'Mechanical Keyboard', 'price' => 89.90, 'stock' => 50],
            ['sku' => 'SKU-MOUSE', 'name' => 'Wireless Mouse', 'price' => 39.50, 'stock' => 100],
            ['sku' => 'SKU-MONITOR', 'name' => '27" 4K Monitor', 'price' => 329.00, 'stock' => 10],
            ['sku' => 'SKU-HEADSET', 'name' => 'Noise-Cancelling Headset', 'price' => 149.99, 'stock' => 5],
            // намеренно одна штука — удобно проверять гонки и нехватку остатка
            ['sku' => 'SKU-LAST-ONE', 'name' => 'Limited Edition Dock', 'price' => 199.00, 'stock' => 1],
        ];

        foreach ($products as $product) {
            Product::updateOrCreate(
                ['sku' => $product['sku']],
                $product,
            );
        }
    }
}
