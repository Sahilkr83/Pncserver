<?php

namespace Paymenter\Extensions\Others\PterodactylDashboard\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\PterodactylDashboard\Services\PterodactylClient;

class DashboardController extends Controller
{
    public function __construct(private PterodactylClient $ptero)
    {
    }

    public function index(Request $request)
    {
        $cards = [];
        $error = null;

        if ($this->ptero->configured()) {
            $services = Service::where('user_id', $request->user()->id)
                ->whereIn('status', [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED, Service::STATUS_PENDING])
                ->with('product')
                ->orderBy('id')
                ->get();

            foreach ($services as $service) {
                try {
                    $server = $this->ptero->server($service->id);
                } catch (\Throwable $e) {
                    $error = 'Some servers could not be loaded right now. Please try again in a moment.';
                    continue;
                }
                if ($server) {
                    $cards[] = $this->card($service, $server);
                }
            }
        }

        return view('pterodactyldashboard::dashboard', [
            'configured' => $this->ptero->configured(),
            'cards' => $cards,
            'error' => $error,
            'poll' => $this->ptero->pollInterval(),
            'appName' => config('app.name', 'Dashboard'),
            'links' => [
                'services' => Route::has('services') ? route('services') : url('/services'),
                'invoices' => Route::has('invoices') ? route('invoices') : url('/invoices'),
            ],
        ]);
    }

    public function resources(Request $request, int $service): JsonResponse
    {
        $svc = $this->owned($request, $service);

        try {
            $server = $this->ptero->server($svc->id);
            if (!$server) {
                return response()->json(['error' => 'Server not found'], 404);
            }
            $r = $this->ptero->resources($server['identifier']);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Panel unavailable'], 502);
        }

        return response()->json($r + ['service_status' => $svc->status]);
    }

    public function power(Request $request, int $service): JsonResponse
    {
        $svc = $this->owned($request, $service);
        $signal = $request->validate(['signal' => ['required', 'in:start,stop,restart']])['signal'];

        if ($svc->status !== Service::STATUS_ACTIVE) {
            return response()->json(['error' => 'This service is not active (suspended or pending).'], 403);
        }

        // Debounce duplicate clicks / repeated requests for 5 seconds. The lock expires on its own.
        if (!Cache::lock('pterodash:power:' . $svc->id, 5)->get()) {
            return response()->json(['error' => 'Please wait a few seconds before sending another action.'], 429);
        }

        try {
            $server = $this->ptero->server($svc->id);
            if (!$server || $server['suspended']) {
                return response()->json(['error' => 'Server is not available.'], 409);
            }
            $this->ptero->power($server['identifier'], $signal);
        } catch (\Throwable $e) {
            Log::warning('PterodactylDashboard: power action failed', [
                'user_id' => $request->user()->id, 'service_id' => $svc->id, 'signal' => $signal,
            ]);

            return response()->json(['error' => 'The panel did not accept the action. Try again shortly.'], 502);
        }

        // Audit trail
        Log::info('PterodactylDashboard: power action', [
            'user_id' => $request->user()->id, 'service_id' => $svc->id, 'signal' => $signal, 'ip' => $request->ip(),
        ]);

        return response()->json(['ok' => true]);
    }

    /** Ownership check on every request. Another customer's id gives a plain 404. */
    private function owned(Request $request, int $id): Service
    {
        return Service::where('id', $id)->where('user_id', $request->user()->id)->firstOrFail();
    }

    private function card(Service $service, array $server): array
    {
        $ids = InvoiceItem::where('reference_type', Service::class)
            ->where('reference_id', $service->id)
            ->pluck('invoice_id');

        $unpaid = Invoice::whereIn('id', $ids)
            ->where('user_id', $service->user_id)
            ->where('status', 'pending')
            ->orderBy('due_at')
            ->get()
            ->map(fn ($i) => [
                'number' => $i->number ?: ('#' . $i->id),
                'due' => $i->due_at?->format('d M Y'),
                'url' => Route::has('invoices.show') ? route('invoices.show', $i->id) : url('/invoices/' . $i->id),
            ])->all();

        $base = $this->ptero->host() . '/server/' . $server['identifier'];

        return [
            'id' => $service->id,
            'name' => $server['name'] ?: ($service->product?->name ?? 'Server'),
            'game' => $server['game'],
            'software' => $server['software'],
            'address' => $server['address'],
            'status' => $service->status,
            'expires_at' => $service->expires_at?->format('d M Y'),
            'days_left' => $service->expires_at
                ? (int) now()->startOfDay()->diffInDays($service->expires_at->copy()->startOfDay(), false)
                : null,
            'memory_mb' => $server['memory_mb'],
            'disk_mb' => $server['disk_mb'],
            'cpu_pct' => $server['cpu_pct'],
            'unpaid' => $unpaid,
            'service_url' => Route::has('services.show') ? route('services.show', $service->id) : url('/services/' . $service->id),
            'upgrade_url' => Route::has('services.upgrade') ? route('services.upgrade', $service->id) : null,
            'resources_url' => route('pterodash.resources', $service->id),
            'power_url' => route('pterodash.power', $service->id),
            'panel' => [
                'Console' => $base,
                'Files' => $base . '/files',
                'Backups' => $base . '/backups',
                'Databases' => $base . '/databases',
                'Schedules' => $base . '/schedules',
                'Subusers' => $base . '/users',
                'Settings' => $base . '/settings',
            ],
        ];
    }
}
