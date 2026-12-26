<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders()
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Production runs behind a reverse proxy (DirectAdmin) that terminates
        // HTTPS and forwards plain HTTP to PHP. Without this, Laravel reads the
        // scheme as http://, so Livewire upload endpoints / Storage::url() /
        // asset() are generated as http://... and the host's HTTP→HTTPS redirect
        // turns Livewire's POST into a GET → MethodNotAllowedHttpException.
        // Trusting the proxy lets Laravel honor X-Forwarded-Proto and emit https.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            // Gerbang config-driven Trip Planner (default mati — masa analitik).
            'trip_planner_auth' => \App\Http\Middleware\TripPlannerAuth::class,
            'trip_planner_limit' => \App\Http\Middleware\TripPlannerDailyLimit::class,
            // App Gate — hanya request bertandatangan dari apps resmi (spec 2026-12-26).
            'app_gate' => \App\Http\Middleware\VerifyAppSignature::class,
        ]);

        // Deteksi bahasa pengunjung (cookie + Accept-Language) untuk homepage
        // dua bahasa / dan /en — lihat app/Http/Middleware/DetectVisitorLocale.php.
        $middleware->web(append: [\App\Http\Middleware\DetectVisitorLocale::class]);

        // Cookie `locale` dibaca/ditulis tanpa enkripsi agar bisa dipasang
        // juga dari luar Laravel (mis. redirect di web server) bila nanti perlu.
        $middleware->encryptCookies(except: [\App\Http\Middleware\DetectVisitorLocale::COOKIE]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();
