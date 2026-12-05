<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\Device;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Initializes tenancy from the authenticated principal (a device or an admin
 * user), never from the domain. Must run after `auth:sanctum` and before
 * route model binding, so bindings are tenant-scoped; bootstrap/app.php
 * sets that priority.
 */
class InitializeTenancyFromToken
{
    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException when there is no tenant-bound principal
     */
    public function handle(Request $request, Closure $next): Response
    {
        $principal = $request->user('sanctum');

        if (! $principal instanceof User && ! $principal instanceof Device) {
            throw new AuthenticationException;
        }

        $company = $principal->tenant;

        if (! $company instanceof Company) {
            throw new AuthenticationException;
        }

        tenancy()->initialize($company);

        return $next($request);
    }

    /**
     * End tenancy after the response, so a long-lived process (or the next
     * request in a test) starts with no tenant and an unscoped token lookup.
     */
    public function terminate(Request $request, Response $response): void
    {
        tenancy()->end();
    }
}
