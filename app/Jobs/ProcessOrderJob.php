<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessOrderJob implements ShouldQueue
{
    use Queueable;

    // три попытки с паузой 5 секунд между ними
    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(public readonly int $orderId) {}

    public function handle(OrderService $orders): void
    {
        $orders->process($this->orderId);
    }

    // если попытки кончились и job упал — помечаем заказ failed, чтобы не висел в pending
    public function failed(Throwable $exception): void
    {
        $order = Order::find($this->orderId);

        if ($order === null || $order->status !== OrderStatus::Pending) {
            return;
        }

        $order->status = OrderStatus::Failed;
        $order->failure_reason = 'Не удалось обработать заказ, попробуйте позже';
        $order->save();
    }
}
