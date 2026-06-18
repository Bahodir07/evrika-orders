<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new OrderService;
    }

    public function test_it_confirms_the_order_and_decrements_stock_when_available(): void
    {
        $product = Product::factory()->create(['price' => 20.00, 'stock' => 5]);
        $order = $this->orderFor($product, quantity: 3, unitPrice: 20.00);

        $this->service->process($order->id);

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertSame('60.00', $order->total_amount);
        $this->assertNull($order->failure_reason);
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_it_sums_the_total_across_multiple_lines(): void
    {
        $a = Product::factory()->create(['price' => 12.50, 'stock' => 10]);
        $b = Product::factory()->create(['price' => 7.25, 'stock' => 10]);

        $order = Order::factory()->create();
        OrderItem::factory()->for($order)->create([
            'product_id' => $a->id, 'quantity' => 2, 'unit_price' => 12.50, 'line_total' => 25.00,
        ]);
        OrderItem::factory()->for($order)->create([
            'product_id' => $b->id, 'quantity' => 4, 'unit_price' => 7.25, 'line_total' => 29.00,
        ]);

        $this->service->process($order->id);

        $this->assertSame('54.00', $order->fresh()->total_amount);
    }

    public function test_it_fails_the_order_without_decrementing_when_stock_is_insufficient(): void
    {
        $product = Product::factory()->create(['price' => 20.00, 'stock' => 1]);
        $order = $this->orderFor($product, quantity: 2, unitPrice: 20.00);

        $this->service->process($order->id);

        $order->refresh();
        $this->assertSame(OrderStatus::Failed, $order->status);
        $this->assertNotNull($order->failure_reason);
        $this->assertNull($order->total_amount);
        // остаток не тронут — ничего не зарезервировали
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_processing_is_idempotent_and_does_not_double_reserve(): void
    {
        $product = Product::factory()->create(['price' => 20.00, 'stock' => 5]);
        $order = $this->orderFor($product, quantity: 3, unitPrice: 20.00);

        $this->service->process($order->id);
        // повторный запуск (ретрай или дубль) должен быть холостым
        $this->service->process($order->id);

        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
        $this->assertSame(2, $product->fresh()->stock);
    }

    private function orderFor(Product $product, int $quantity, float $unitPrice): Order
    {
        $order = Order::factory()->create();

        OrderItem::factory()->for($order)->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => round($unitPrice * $quantity, 2),
        ]);

        return $order;
    }
}
