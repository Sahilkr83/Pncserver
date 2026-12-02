<?php

namespace App\Admin\Pages\Reseller;

use App\ResellerCore\Activity;
use App\ResellerCore\ApplicationQueue;
use App\ResellerCore\KycOcr;
use App\ResellerCore\Settings;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class AiVerification extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Reseller Management';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-scan-2-line';

    protected static ?string $title = 'AI Verification';

    protected static ?string $slug = 'reseller/ai-verification';

    protected string $view = 'admin.reseller.ai-verification';

    public array $limits = [];

    #[Locked]
    public bool $ocrChecked = false;

    #[Locked]
    public ?array $ocrHealth = null;

    public function checkOcr(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->ocrHealth = KycOcr::health(auth()->user());
        $this->ocrChecked = true;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->limits = ApplicationQueue::limits();
    }

    public function saveLimits(): void
    {
        abort_unless(static::canAccess(), 403);
        $limits = array_map('intval', Validator::make($this->limits, [
            'max_active' => ['required', 'integer', 'between:1,10'],
            'max_waiting' => ['required', 'integer', 'between:1,500'],
            'inactivity_seconds' => ['required', 'integer', 'between:60,600', 'lte:duration_seconds'],
            'duration_seconds' => ['required', 'integer', 'between:60,1800'],
            'waiting_seconds' => ['required', 'integer', 'between:60,3600'],
        ])->validate());
        DB::transaction(function () use ($limits) {
            $settings = Settings::query()->lockForUpdate()->findOrFail(1);
            $configuration = $settings->configuration;
            $previous = $configuration['application_queue'] ?? config('reseller.queue');
            if ($previous !== $limits) {
                $configuration['application_queue'] = $limits;
                $settings->configuration = $configuration;
                $settings->saveOrFail();
                Activity::record(auth()->user(), 'queue_admissions_updated', metadata: ['before' => $previous, 'after' => $limits]);
            }
        });
        \Filament\Notifications\Notification::make()->title('Application queue settings saved')->success()->send();
    }

    public static function canAccess(): bool
    {
        return (auth()->user()?->hasPermission('admin.reseller.settings.manage') ?? false)
            && Schema::hasTable('reseller_events');
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        try {
            return ['queue' => app(ApplicationQueue::class)->stats()];
        } catch (ValidationException) {
            return ['queue' => null];
        }
    }

    public function setAdmissionsPaused(bool $paused): void
    {
        abort_unless(static::canAccess(), 403);
        app(ApplicationQueue::class)->pause($paused);
        Activity::record(auth()->user(), 'queue_admissions_updated', metadata: ['paused' => $paused]);
    }

    public function sweepExpiredSessions(): void
    {
        abort_unless(static::canAccess(), 403);
        app(ApplicationQueue::class)->stats();
        Activity::record(auth()->user(), 'queue_expired_sessions_swept');
    }
}
