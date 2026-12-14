<?php

use App\Http\Middleware\VerifierCompteActif;
use App\Http\Middleware\VerifierRole;
use App\Console\Commands\ServeCommand;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([ServeCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        // Contrôle des rôles : ->middleware('role:administrateur,scolarite')
        $middleware->alias([
            'role' => VerifierRole::class,
            'actif' => VerifierCompteActif::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
