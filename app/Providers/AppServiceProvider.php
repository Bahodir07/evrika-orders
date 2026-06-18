<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Регистрация сервисов приложения.
     */
    public function register(): void
    {
        //
    }

    /**
     * Инициализация сервисов приложения.
     */
    public function boot(): void
    {
        // отдаём ресурсы плоским объектом, без обёртки "data"
        JsonResource::withoutWrapping();
    }
}
