<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BusinessApiMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->business_id || !in_array($user->role, ['shop-owner', 'staff'], true)) {
            return response()->json([
                'message' => __('Forbidden. Store account access required.'),
            ], 403);
        }

        return $next($request);
    }
}
