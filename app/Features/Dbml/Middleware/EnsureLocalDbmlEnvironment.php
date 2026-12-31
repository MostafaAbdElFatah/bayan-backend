<?php

declare(strict_types=1);

namespace App\Features\Dbml\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict DBML Studio routes strictly to the local development environment.
 */
final class EnsureLocalDbmlEnvironment
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->isLocal(), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
