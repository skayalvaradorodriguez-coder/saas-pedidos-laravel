<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * GET /api/health — endpoint ligero de salud.
 * Lo usan los healthchecks de Docker (servicios api y web) y los scripts de medición.
 * Responde 200 solo si PostgreSQL y Redis (cuando se usa para colas/caché) responden.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
            $db = 'ok';
        } catch (Throwable) {
            $db = 'error';
        }

        $redis = 'no_usado';
        if ($this->usaRedis()) {
            try {
                Redis::connection()->ping();
                $redis = 'ok';
            } catch (Throwable) {
                $redis = 'error';
            }
        }

        $ok = $db === 'ok' && $redis !== 'error';

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',
            'database' => $db,
            'redis' => $redis,
            'queue' => config('queue.default'),
            'tenants' => $db === 'ok' ? DB::table('tenants')->where('active', true)->count() : null,
            'time' => now()->toIso8601String(),
        ], $ok ? 200 : 503);
    }

    private function usaRedis(): bool
    {
        return in_array('redis', [
            config('queue.default'),
            config('cache.default'),
            config('session.driver'),
        ], true);
    }
}
