<?php

namespace Paymenter\Extensions\Others\ControlX\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Services\CommandService;
use Paymenter\Extensions\Others\ControlX\Services\MetricsService;
use Paymenter\Extensions\Others\ControlX\Services\PairingService;
use Paymenter\Extensions\Others\ControlX\Support\Settings;

/** Endpoints used by the agent only. No endpoint accepts a command string. */
class AgentController extends Controller
{
    /** POST /api/controlx/v1/pair */
    public function pair(Request $request, PairingService $pairing): JsonResponse
    {
        if (strlen($request->getContent()) > 4096) {
            return response()->json(['error' => 'payload_too_large'], 413);
        }

        $v = Validator::make($request->json()->all(), [
            'token' => ['required', 'string', 'regex:/^cxp_[A-Za-z0-9]{40}$/'],
            'hostname' => 'nullable|string|max:255',
            'os' => 'nullable|string|max:120',
            'arch' => 'nullable|string|max:20',
            'agent_version' => ['nullable', 'string', 'regex:/^[0-9A-Za-z.+-]{1,32}$/'],
        ]);
        if ($v->fails()) {
            return response()->json(['error' => 'invalid_request'], 422);
        }
        $data = $v->validated();

        $result = $pairing->redeem($data['token'], $data, $request->ip());
        if ($result === null) {
            // Same answer for unknown, expired, reused and revoked tokens: nothing to learn from it.
            return response()->json(['error' => 'invalid_token'], 401);
        }

        return response()->json([
            'agent_id' => $result['vps']->id,
            'credential' => $result['credential'],
            'api_base' => Settings::baseUrl() . '/api/controlx/v1',
            'config' => Settings::agentConfig(),
        ]);
    }

    /** POST /api/controlx/v1/heartbeat */
    public function heartbeat(Request $request, MetricsService $metrics): JsonResponse
    {
        return response()->json($metrics->heartbeat($this->vps($request), $request->json()->all()));
    }

    /** POST /api/controlx/v1/metrics */
    public function metrics(Request $request, MetricsService $metrics): JsonResponse
    {
        $result = $metrics->ingest($this->vps($request), $request->json()->all());

        return response()->json($result['body'], $result['status']);
    }

    /** GET /api/controlx/v1/commands/next */
    public function nextCommand(Request $request, CommandService $commands): JsonResponse
    {
        $command = $commands->nextFor($this->vps($request));
        $payload = null;

        if ($command && $command->type === CommandService::TYPE_PASSWORD) {
            $payload = $commands->takePasswordPayload($command);
            if ($payload === null) {
                $command = null;
            }
        }

        $data = null;
        if ($command) {
            $data = [
                'id' => $command->uuid,
                'type' => $command->type,
                'expires_at' => $command->expires_at->getTimestamp(),
            ];
            if ($payload !== null) {
                $data['payload'] = $payload;
            }
        }

        return response()->json(['command' => $data])->header('Cache-Control', 'no-store');
    }

    /** POST /api/controlx/v1/commands/{id}/result */
    public function commandResult(Request $request, string $id, CommandService $commands): JsonResponse
    {
        $v = Validator::make($request->json()->all(), [
            'status' => 'required|string|in:' . implode(',', CommandService::AGENT_STATUSES),
            'message' => 'nullable|string|max:500',
        ]);
        if ($v->fails() || ! preg_match('/^[0-9a-f-]{36}$/', $id)) {
            return response()->json(['error' => 'invalid_request'], 422);
        }
        $d = $v->validated();

        $command = $commands->recordResult($this->vps($request), $id, $d['status'], $d['message'] ?? null);
        if (! $command) {
            // Unknown id, someone else's command, or a status change that is not allowed.
            return response()->json(['error' => 'command_not_found'], 404);
        }

        return response()->json(['ok' => true, 'status' => $command->status]);
    }

    private function vps(Request $request): MonitoredVps
    {
        return $request->attributes->get('controlx_vps');
    }
}
