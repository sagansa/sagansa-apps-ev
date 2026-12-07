<?php

namespace App\Http\Middleware;

use App\Models\TripPlan;
use Closure;
use Illuminate\Http\Request;

/**
 * Kuota harian per user (kerangka 2026-12-07): env
 * TRIP_PLANNER_DAILY_LIMIT (0 = tanpa batas — masa analisis data). Aktif →
 * hitungan plan milik user yang dibuat hari ini; melewati batas → 429
 * `daily_limit_reached` (pesan siap-tampil di app).
 */
class TripPlannerDailyLimit
{
    public function handle(Request $request, Closure $next)
    {
        $limit = (int) config('services.trip_planner.daily_limit', 0);
        $user = $request->user('sanctum');

        if ($limit > 0 && $user) {
            $used = TripPlan::query()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', now()->startOfDay())
                ->count();

            if ($used >= $limit) {
                return response()->json([
                    'success' => false,
                    'status' => 'error',
                    'message' => 'daily_limit_reached',
                    'detail' => "Kuota {$limit}x hitung rute per hari sudah tercapai — coba lagi besok.",
                ], 429);
            }
        }

        return $next($request);
    }
}
