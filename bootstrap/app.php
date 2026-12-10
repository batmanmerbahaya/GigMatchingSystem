<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A verify link from an email that has expired, was replaced by a newer one, or was opened
        // while logged in as another account: say what happened instead of a bare 403 page.
        $exceptions->render(function (InvalidSignatureException|AccessDeniedHttpException $e, Request $request) {
            if (! $request->routeIs('verification.verify') || ! $request->user()) {
                return null;
            }

            $message = match (true) {
                $e instanceof InvalidSignatureException => 'That verification link has expired or is incomplete. Select Resend link to receive a new one.',
                (string) $request->route('id') === (string) $request->user()->getKey() => 'That verification link is for an email address you have since changed. Select Resend link to receive a new one.',
                default => 'That verification link belongs to another account. Log out, then open the link again and log in with the account it was sent to.',
            };

            return redirect()->to($request->user()->homeUrl())->with('error', $message);
        });

        // Too many tries on a form: the message goes under the form, and nothing typed is lost.
        // The Log in / Sign up ticket asks for JSON and shows its own message.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }
            $wait = 'Too many attempts. Please wait '.($e->getHeaders()['Retry-After'] ?? 60).' seconds and try again.';

            return match (true) {
                $request->routeIs('verification.send') => back()->with('error', $wait),
                $request->routeIs('login', 'register', 'password.email', 'password.store') => back()->withInput($request->except('password', 'password_confirmation'))->withErrors(['email' => $wait]),
                default => null,
            };
        });
    })->create();
