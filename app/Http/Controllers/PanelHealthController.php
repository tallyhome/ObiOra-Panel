<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\PanelInfrastructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PanelHealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $diagnostics = PanelInfrastructure::diagnostics(true);

        if ($this->maySeeFullDiagnostics($request)) {
            return response()->json($diagnostics);
        }

        return response()->json([
            'ready' => (bool) ($diagnostics['ready'] ?? false),
            'database' => (bool) ($diagnostics['database'] ?? false),
            'redis' => $diagnostics['redis'] ?? null,
            'disk_ok' => (bool) ($diagnostics['disk_ok'] ?? false),
        ]);
    }

    private function maySeeFullDiagnostics(Request $request): bool
    {
        $ip = (string) $request->ip();

        if (in_array($ip, ['127.0.0.1', '::1'], true)) {
            return true;
        }

        $token = (string) config('obiora.health_token', '');

        if ($token === '') {
            return false;
        }

        $provided = (string) ($request->header('X-Obiora-Health-Token') ?: $request->query('token', ''));

        return hash_equals($token, $provided);
    }
}
