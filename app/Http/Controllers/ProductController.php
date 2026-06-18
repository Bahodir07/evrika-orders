<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    /**
     * GET /products — каталог с текущими остатками (нужен фронту для выбора позиций).
     */
    public function index(): JsonResponse
    {
        return response()->json(
            Product::orderBy('id')->get(['id', 'name', 'sku', 'price', 'stock'])
        );
    }
}
