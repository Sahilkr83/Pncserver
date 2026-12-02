<?php

namespace Paymenter\Extensions\Others\KYC\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\KYC\Models\AuditLog;
use Paymenter\Extensions\Others\KYC\Models\Hold;
use Paymenter\Extensions\Others\KYC\Models\Suspension;
use Paymenter\Extensions\Others\KYC\Services\KycService;

class Index extends Component
{
    use WithFileUploads;

    public $kind = 'aadhaar';

    public $full_name = '';

    public $doc_number = '';

    public $front;

    public $back;

    public $selfie;

    public $agree = false;

    public $notice = '';

    public function mount(): void
    {
        $this->notice = (string) session('kyc_notice', '');
        $v = KycService::verification(Auth::id());
        if ($v->doc_kind && in_array($v->doc_kind, KycService::KINDS, true)) {
            $this->kind = $v->doc_kind;
        }
        $this->full_name = $v->full_name ?: trim((string) (Auth::user()->name ?? ''));
    }

    public function selectKind(string $kind): void
    {
        if (in_array($kind, KycService::KINDS, true)) {
            $this->kind = $kind;
            $this->resetValidation();
        }
    }

    protected function maxKb(): int
    {
        return max(1, (int) KycService::cfg('max_file_mb', 5)) * 1024;
    }

    // instant feedback when a photo is picked
    public function updatedFront(): void
    {
        $this->validateOnly('front', ['front' => ['required', 'mimes:jpg,jpeg,png,webp', 'max:' . $this->maxKb()]], [], ['front' => __('kyc::messages.front_side')]);
    }

    public function updatedBack(): void
    {
        $this->validateOnly('back', ['back' => ['required', 'mimes:jpg,jpeg,png,webp', 'max:' . $this->maxKb()]], [], ['back' => __('kyc::messages.back_side')]);
    }

    public function updatedSelfie(): void
    {
        $this->validateOnly('selfie', ['selfie' => ['required', 'mimes:jpg,jpeg,png,webp', 'max:' . $this->maxKb()]], [], ['selfie' => __('kyc::messages.selfie_title')]);
    }

    public function clearSelfie(): void
    {
        $this->selfie = null;
        $this->resetValidation('selfie');
    }

    public function submit(): void
    {
        $this->doc_number = KycService::normalizeNumber($this->doc_number);
        $kb = $this->maxKb();

        $this->validate([
            'kind' => ['required', Rule::in(KycService::KINDS)],
            'full_name' => ['required', 'string', 'min:3', 'max:100', "regex:/^[\\pL\\s.'\\-]+$/u"],
            'doc_number' => ['required', function ($attr, $value, $fail) {
                if (!KycService::validNumber($this->kind, (string) $value)) {
                    $fail(__('kyc::messages.bad_number'));
                }
            }],
            'front' => ['required', 'mimes:jpg,jpeg,png,webp', 'max:' . $kb],
            'back' => [KycService::backRequired($this->kind) ? 'required' : 'nullable', 'mimes:jpg,jpeg,png,webp', 'max:' . $kb],
            'selfie' => [KycService::selfieRequired() ? 'required' : 'nullable', 'mimes:jpg,jpeg,png,webp', 'max:' . $kb],
            'agree' => ['accepted'],
        ], [], [
            'kind' => __('kyc::messages.doc_type'), 'full_name' => __('kyc::messages.full_name'),
            'doc_number' => __('kyc::messages.doc_number'), 'front' => __('kyc::messages.front_side'),
            'back' => __('kyc::messages.back_side'), 'agree' => __('kyc::messages.agree_short'), 'selfie' => __('kyc::messages.selfie_title'),
        ]);

        try {
            KycService::submitKyc(Auth::user(), $this->kind, $this->full_name, $this->doc_number, $this->front, $this->back, $this->selfie);
            $this->reset(['front', 'back', 'selfie', 'agree', 'doc_number']);
            $this->notify(__('kyc::messages.submitted'), 'success');
        } catch (\Throwable $e) {
            $this->addError('front', $e->getMessage());
        }
    }

    public function render()
    {
        $user = Auth::user();
        $v = KycService::verification($user->id);
        $cleared = in_array($v->status, KycService::CLEARED, true);

        $daysLeft = null;
        if ($v->deadline_at && !$cleared) {
            $daysLeft = (int) ceil(now()->diffInDays($v->deadline_at, false));
        }

        return view('kyc::index', [
            'v' => $v,
            'docs' => $v->documents()->orderBy('id')->get(),
            'timeline' => AuditLog::where('user_id', $user->id)
                ->whereIn('action', ['submit', 'approve', 'reject', 'waive', 'requested', 'hold', 'release', 'replace', 'suspend', 'suspend_service', 'restore_service'])
                ->orderByDesc('id')->limit(8)->get(),
            'step' => match ($v->status) {
                'pending' => 2, 'approved', 'waived' => 3, default => 1,
            },
            'cleared' => $cleared,
            'forced' => KycService::mustCompleteKyc($user),
            'blocked' => KycService::shouldBlockOrder($user),
            'holds' => Hold::where('user_id', $user->id)->where('state', 'held')->count(),
            'suspended' => Suspension::where('user_id', $user->id)->where('state', 'suspended')->count(),
            'canEdit' => in_array($v->status, ['unverified', 'rejected']),
            'kinds' => KycService::KINDS,
            'backRequired' => KycService::backRequired($this->kind),
            'daysLeft' => $daysLeft,
            'accent' => KycService::cfg('accent_color'),
            'selfieRequired' => KycService::selfieRequired(),
            'maxMb' => (int) KycService::cfg('max_file_mb', 5),
        ])->layout('layouts.app');
    }
}
