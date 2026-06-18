<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Jobs\ProcessOrderJob;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class OrderService
{
    /**
     * Создаём заказ в статусе pending и отправляем в очередь.
     * Остатки и сумму считаем уже в фоне, в process().
     *
     * @param  array{customer: array{name: string, email: string}, items: array<int, array{product_id: int, quantity: int}>}  $data
     */
    public function place(array $data): Order
    {
        $quantities = $this->mergeQuantities($data['items']);

        // запоминаем цену на момент заказа
        $prices = Product::whereIn('id', array_keys($quantities))->pluck('price', 'id');

        $order = DB::transaction(function () use ($data, $quantities, $prices) {
            $order = Order::create([
                'customer_name' => $data['customer']['name'],
                'customer_email' => $data['customer']['email'],
                'status' => OrderStatus::Pending,
            ]);

            foreach ($quantities as $productId => $quantity) {
                $price = (float) $prices[$productId];

                $order->items()->create([
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'line_total' => round($price * $quantity, 2),
                ]);
            }

            return $order;
        });

        ProcessOrderJob::dispatch($order->id);

        return $order->load('items');
    }

    /**
     * Обработка заказа: проверяем остатки, резервируем и считаем сумму.
     * Всё в транзакции, товары берём с lockForUpdate, чтобы при параллельных
     * заказах не списать один и тот же остаток дважды.
     */
    public function process(int $orderId): void
    {
        DB::transaction(function () use ($orderId) {
            $order = Order::with('items')->find($orderId);

            // заказа нет или его уже обработали раньше — ничего не делаем
            if (! $order || $order->status !== OrderStatus::Pending) {
                return;
            }

            // сначала блокируем товары и проверяем, что всего хватает
            $products = [];

            foreach ($order->items as $item) {
                $product = Product::where('id', $item->product_id)->lockForUpdate()->first();

                if (! $product || $product->stock < $item->quantity) {
                    $order->status = OrderStatus::Failed;
                    $order->failure_reason = $product
                        ? "Не хватает на складе: {$product->sku} (нужно {$item->quantity}, есть {$product->stock})"
                        : "Товара #{$item->product_id} больше нет";
                    $order->save();

                    return;
                }

                $products[$item->product_id] = $product;
            }

            // всё на месте — списываем остатки и считаем сумму
            $total = 0;

            foreach ($order->items as $item) {
                $product = $products[$item->product_id];
                $product->stock -= $item->quantity;
                $product->save();

                $total += $item->line_total;
            }

            $order->status = OrderStatus::Confirmed;
            $order->total_amount = round($total, 2);
            $order->save();
        });
    }

    /**
     * Складываем одинаковые товары в одну позицию.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     * @return array<int, int>
     */
    private function mergeQuantities(array $items): array
    {
        $quantities = [];

        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $quantities[$productId] = ($quantities[$productId] ?? 0) + (int) $item['quantity'];
        }

        return $quantities;
    }
}
