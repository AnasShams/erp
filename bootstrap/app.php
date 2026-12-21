<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // shortcut: trusts every proxy; fine while the only way in is the host's load balancer, restrict the list if that changes.
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('platform*') ? route('platform.login') : route('login'));
        $middleware->validateCsrfTokens(except: ['billing/webhook']);   // Tap cannot send a token; the webhook is proven by its signature instead
        $middleware->encryptCookies(except: ['locale']);   // just 'en' or 'ar'; plain text lets the language be read before anything else runs
        $middleware->web(append: [\App\Http\Middleware\SetLocale::class, \App\Http\Middleware\SupportSession::class]);
        // Must run after the session starts and before the auth check, or the stand-in user is never seen.
        $middleware->prependToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, \App\Http\Middleware\SupportSession::class);
        $middleware->alias([
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'company' => \App\Http\Middleware\SetCompany::class,
            'feature' => \App\Http\Middleware\RequireFeature::class,
            'platform' => \App\Http\Middleware\EnsurePlatformUser::class,
        ]);
        // The company must be known before {order}, {invoice}... are looked up from the URL.
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\SetCompany::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
