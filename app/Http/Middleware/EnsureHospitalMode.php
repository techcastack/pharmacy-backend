<?php

namespace App\Http\Middleware;

use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHospitalMode
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $business = $user?->business_id ? Business::find($user->business_id) : null;

        if (! $business || ($business->app_mode ?? 'pharmacy') !== 'hospital') {
            return response()->json([
                'message' => __('Hospital (HMS) module is disabled for this account. Switch Operating Mode to Hospital in Store Settings to enable it.'),
                'code' => 'HOSPITAL_MODE_REQUIRED',
            ], 403);
        }

        return $next($request);
    }
}
