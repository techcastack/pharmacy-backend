<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessPermission
{
    /**
     * Enforce per-module visibility permissions for business `staff` users.
     * Supports pipe-delimited modules (OR logic), e.g. `biz.perm:hms-opd|hms-rx,read`.
     */
    public function handle(Request $request, Closure $next, string $modules, string $action = 'read'): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => __('Unauthenticated.')], 401);
        }

        // Owners and platform admins always have full access
        if (in_array($user->role, ['shop-owner', 'superadmin', 'admin', 'manager'], true)) {
            return $next($request);
        }

        // Legacy staff accounts with null visibility keep full backward compatibility
        if ($user->visibility === null) {
            return $next($request);
        }

        $visibility = is_array($user->visibility) ? $user->visibility : [];
        foreach (explode('|', $modules) as $mod) {
            $key = trim($mod);
            if ($key !== '' && ($visibility[$key][$action] ?? null) === '1') {
                return $next($request);
            }
        }

        return response()->json([
            'message' => __('You do not have permission to access this module (:module).', ['module' => $modules]),
            'code' => 'PERMISSION_DENIED',
        ], 403);
    }
}
