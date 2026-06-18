<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    /**
     * POST /orders — принимаем заказ, сохраняем как pending и ставим обработку в очередь.
     */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orders->place($request->validated());

        return OrderResource::make($order)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * GET /orders/{order} — текущий статус, позиции и итоговая сумма.
     */
    public function show(Order $order): OrderResource
    {
        return OrderResource::make($order->load('items'));
    }
}
