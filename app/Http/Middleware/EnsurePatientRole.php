<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePatientRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isPatient() || $user->status !== 'active') {
            abort(403, 'This endpoint is available to active patient accounts only.');
        }

        return $next($request);
    }
}
