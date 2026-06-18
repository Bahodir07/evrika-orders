<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\ProcessOrderJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CreateOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_pending_order_and_queues_processing(): void
    {
        Queue::fake();

        $product = Product::factory()->create(['price' => 25.00, 'stock' => 10]);

        $response = $this->postJson('/orders', [
            'customer' => ['name' => 'Ada Lovelace', 'email' => 'ada@example.com'],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', OrderStatus::Pending->value)
            ->assertJsonPath('total_amount', null)
            ->assertJsonPath('items.0.unit_price', '25.00')
            ->assertJsonPath('items.0.line_total', '50.00');

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('id'),
            'customer_email' => 'ada@example.com',
            'status' => OrderStatus::Pending->value,
        ]);

        Queue::assertPushed(
            ProcessOrderJob::class,
            fn (ProcessOrderJob $job) => $job->orderId === $response->json('id'),
        );
    }

    public function test_it_merges_duplicate_products_into_a_single_line(): void
    {
        Queue::fake();

        $product = Product::factory()->create(['price' => 10.00, 'stock' => 10]);

        $response = $this->postJson('/orders', [
            'customer' => ['name' => 'Grace Hopper', 'email' => 'grace@example.com'],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.quantity', 4);
    }

    public function test_it_rejects_invalid_payloads_with_422(): void
    {
        $response = $this->postJson('/orders', [
            'customer' => ['name' => '', 'email' => 'not-an-email'],
            'items' => [],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['customer.name', 'customer.email', 'items']);
    }

    public function test_it_rejects_unknown_products_with_422(): void
    {
        $response = $this->postJson('/orders', [
            'customer' => ['name' => 'Alan Turing', 'email' => 'alan@example.com'],
            'items' => [
                ['product_id' => 999999, 'quantity' => 1],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.product_id']);
    }

    public function test_it_returns_order_status_items_and_total(): void
    {
        $order = Order::factory()
            ->has(OrderItem::factory()->state([
                'quantity' => 2,
                'unit_price' => 15.00,
                'line_total' => 30.00,
            ]), 'items')
            ->create([
                'status' => OrderStatus::Confirmed,
                'total_amount' => 30.00,
            ]);

        $this->getJson("/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('status', OrderStatus::Confirmed->value)
            ->assertJsonPath('total_amount', '30.00')
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.quantity', 2);
    }

    public function test_it_returns_404_for_an_unknown_order(): void
    {
        $this->getJson('/orders/999999')->assertNotFound();
    }
}
