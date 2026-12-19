<?php

namespace App\Providers;

use App\Support\PermissionGate;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Blade::if('canAction', function (string $module, string $action): bool {
            return PermissionGate::allows($module, $action);
        });
    }
}