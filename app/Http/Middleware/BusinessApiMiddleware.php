<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        // Optional multi-branch context override via verified X-Business-Id header
        $headerBizId = $request->header('X-Business-Id');
        if ($headerBizId !== null && $headerBizId !== '' && ctype_digit((string) $headerBizId)) {
            $requestedBizId = (int) $headerBizId;
            if ($requestedBizId !== (int) $user->business_id) {
                $pivot = DB::table('business_user')
                    ->where('user_id', $user->id)
                    ->where('business_id', $requestedBizId)
                    ->first();

                if (!$pivot) {
                    return response()->json([
                        'message' => __('You do not have access to this branch/store.'),
                        'code' => 'BRANCH_ACCESS_DENIED',
                    ], 403);
                }

                // In-memory override only (does not persist to DB)
                $user->business_id = $requestedBizId;
                $user->role = $pivot->role ?: $user->role;
                $user->hms_doctor_id = $pivot->hms_doctor_id;
                $user->staff_preset = $pivot->staff_preset;
                $user->visibility = $pivot->visibility ? json_decode($pivot->visibility, true) : null;
                $user->unsetRelation('business');
            }
        }

        return $next($request);
    }
}
