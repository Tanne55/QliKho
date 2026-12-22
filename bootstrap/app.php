<?php

/*
|--------------------------------------------------------------------------
| Create The Application
|--------------------------------------------------------------------------
*/

$app = new Illuminate\Foundation\Application(
    $_ENV['APP_BASE_PATH'] ?? dirname(__DIR__)
);

/*
|--------------------------------------------------------------------------
| Bind Important Interfaces
|--------------------------------------------------------------------------
*/

$app->singleton(
    Illuminate\Contracts\Http\Kernel::class,
    App\Http\Kernel::class
);

$app->singleton(
    Illuminate\Contracts\Console\Kernel::class,
    App\Console\Kernel::class
);

$app->singleton(
    Illuminate\Contracts\Debug\ExceptionHandler::class,
    App\Exceptions\Handler::class
);

/*
|--------------------------------------------------------------------------
| CHUYỂN ĐỔI LOGIC ROUTING & MIDDLEWARE CHO LARAVEL 9
|--------------------------------------------------------------------------
*/
$app->booted(function () use ($app) {
    $router = $app->make(Illuminate\Routing\Router::class);

    // 1. Tương đương với ->withRouting()
    $router->middleware('web')
        ->group(base_path('routes/web.php'));

    $router->middleware('api')
        ->prefix('api')
        ->group(base_path('routes/api.php'));

    // 2. Tương đương với ->withMiddleware()
    // (Thêm trực tiếp một middleware chạy global cho mọi request của ứng dụng)
    // $router->pushMiddleware(App\Http\Middleware\YourCustomMiddleware::class);
});

/*
|--------------------------------------------------------------------------
| Return The Application
|--------------------------------------------------------------------------
*/

return $app;
