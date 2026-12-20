<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminApiMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || in_array($user->role, ['shop-owner', 'staff'], true)) {
            return response()->json([
                'message' => __('Forbidden. Admin access required.'),
            ], 403);
        }

        return $next($request);
    }
}
