<?php

namespace App\Livewire\Client;

use App\Livewire\Component;
use App\ResellerCore\Account;
use App\ResellerCore\Application;
use App\ResellerCore\ApplicationDraft;
use App\ResellerCore\ApplicationQueue;
use App\ResellerCore\FormSchema;
use App\ResellerCore\Eligibility;
use App\ResellerCore\Settings;
use App\ResellerCore\Workflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class ResellerApplication extends Component
{
    use WithPagination;

    #[Locked]
    public ?string $reference = null;

    #[Locked]
    public ?int $formVersion = null;

    #[Locked]
    public ?int $termsVersion = null;

    #[Locked]
    public ?int $settingsRevision = null;

    #[Locked]
    public ?string $queueToken = null;

    #[Locked]
    public ?int $queueExpiry = null;

    #[Locked]
    public ?int $queuePosition = null;

    public $serviceId = '';

    public array $answers = [];

    public $accepted = false;

    public $message = '';

    public function mount(?string $reference = null): void
    {
        abort_unless(auth()->check(), 401);
        abort_unless(Schema::hasTable('reseller_settings'), 503);
        $this->reference = $reference;
        $settings = Settings::findOrFail(1);
        $this->formVersion = $settings->active_form_id;
        $this->termsVersion = $settings->terms_version;
        $this->settingsRevision = $settings->revision;
        if ($reference === null) {
            $this->refreshQueue(app(ApplicationQueue::class));
        }
    }

    public function joinQueue(ApplicationQueue $queue): void
    {
        $actor = auth()->user();
        abort_unless($actor, 401);
        $this->limitAction('join-queue', $actor->id);
        $settings = Settings::with('activeForm')->findOrFail(1);
        $latest = Application::where('user_id', $actor->id)->latest('id')->first();
        $program = $settings->configuration;
        if (!$settings->activeForm || FormSchema::requiresDocumentProcessing($settings->activeForm->fields)
            || !Workflow::canApply($latest, $program) || Account::where('user_id', $actor->id)->exists()
            || Eligibility::forCustomer($actor->id, $program['products'])->count() < Eligibility::minimum($program)) {
            throw ValidationException::withMessages(['queue' => __('reseller.queue.ineligible')]);
        }

        $this->applyQueueState($queue->join($actor->id), $actor->id);
    }

    public function refreshQueue(ApplicationQueue $queue): void
    {
        $customer = auth()->id();
        abort_unless($customer, 401);
        try {
            $this->applyQueueState($queue->status($customer), $customer);
        } catch (ValidationException $e) {
            $this->queueToken = null;
            $this->queueExpiry = null;
            $this->addError('queue', $e->validator->errors()->first());
        }
    }

    public function leaveQueue(ApplicationQueue $queue): void
    {
        $customer = auth()->id();
        abort_unless($customer, 401);
        $queue->leave($customer, $this->queueToken);
        $this->applyQueueState($queue->status($customer), $customer);
    }

    public function saveDraft(ApplicationQueue $queue): void
    {
        $customer = auth()->id();
        abort_unless($customer, 401);
        $this->limitAction('save-draft', $customer);
        DB::transaction(function () use ($queue, $customer) {
            \App\Models\User::whereKey($customer)->lockForUpdate()->firstOrFail();
            $queue->requireSession($customer, $this->queueToken, activity: true);
            $settings = Settings::with('activeForm')->findOrFail(1);
            $latest = Application::where('user_id', $customer)->latest('id')->first();
            if (!$settings->activeForm || $settings->active_form_id !== $this->formVersion
                || !Workflow::canApply($latest, $settings->configuration) || Account::where('user_id', $customer)->exists()) {
                throw ValidationException::withMessages(['queue' => __('reseller.queue.ineligible')]);
            }
            $form = $settings->activeForm;
            $answers = FormSchema::draftAnswers($form->fields, $this->answers);
            ApplicationDraft::updateOrCreate(['user_id' => $customer], [
                'form_version_id' => $form->id,
                'payload' => [
                    'answers' => $answers,
                    'service_id' => filter_var($this->serviceId, FILTER_VALIDATE_INT) ?: null,
                ],
            ]);
        });
        $this->refreshQueue($queue);
    }

    private function applyQueueState(array $state, int $customer): void
    {
        if ($state['token'] && $state['token'] !== $this->queueToken) {
            $draft = ApplicationDraft::where('user_id', $customer)->where('form_version_id', $this->formVersion)->first();
            $this->answers = $draft?->payload['answers'] ?? [];
            $this->serviceId = $draft?->payload['service_id'] ?? '';
            $this->accepted = false;
        }
        if (!$state['token'] && $this->queueToken) {
            $this->reset('answers', 'serviceId', 'accepted');
        }
        $this->queueToken = $state['token'];
        $this->queueExpiry = $state['expires'];
        $this->queuePosition = $state['position'];
    }

    public function submit(ApplicationQueue $queue)
    {
        $actor = auth()->user();
        abort_unless($actor, 401);
        $this->limitAction('submit', $actor->id);
        $this->validate(['serviceId' => ['required', 'integer', 'min:1'], 'accepted' => ['accepted']]);
        $application = Workflow::submitFromQueue($actor, $queue, $this->queueToken, [
            'form_version' => $this->formVersion, 'terms_version' => $this->termsVersion,
            'settings_revision' => $this->settingsRevision, 'service_id' => $this->serviceId,
            'accepted' => $this->accepted, 'answers' => $this->answers,
        ]);
        session()->flash('reseller_success', Settings::findOrFail(1)->configuration['success_message']);

        return $this->redirectRoute('reseller.show', ['reference' => $application->reference]);
    }

    public function respond(): void
    {
        $actor = auth()->user();
        abort_unless($actor && $this->reference, 404);
        $this->limitAction('respond', $actor->id);
        $this->validate(['message' => ['required', 'string', 'max:4000']]);
        Workflow::customerAction($actor, $this->reference, 'responded', $this->message);
        $this->reset('message');
    }

    public function withdraw(): void
    {
        $actor = auth()->user();
        abort_unless($actor && $this->reference, 404);
        Workflow::customerAction($actor, $this->reference, 'withdrawn', null);
    }

    private function limitAction(string $action, int $user): void
    {
        $key = "reseller:$action:$user";
        abort_if(RateLimiter::tooManyAttempts($key, 8), 429);
        RateLimiter::hit($key, 60);
    }

    public function render()
    {
        $actor = auth()->user();
        abort_unless($actor, 401);
        $owned = Application::where('user_id', $actor->id);
        $latest = (clone $owned)->latest('id')->first();
        $application = $this->reference ? (clone $owned)->where('reference', $this->reference)->firstOrFail() : $latest;
        if ($application && !$this->reference) {
            $this->reference = $application->reference;
        }
        $application?->load(['form', 'events' => fn ($query) => $query->where('customer_visible', true)]);
        $settings = Settings::with('activeForm')->findOrFail(1);
        $account = Account::where('user_id', $actor->id)->first();
        $canApply = !$account && (!$application || $application->is($latest))
            && Workflow::canApply($latest, $settings->configuration);

        $program = $settings->configuration;
        $machines = !$account ? Eligibility::forCustomer($actor->id, $program['products']) : collect();
        $minimum = Eligibility::minimum($program);
        $eligibleToJoin = $canApply && $settings->activeForm && $machines->count() >= $minimum;
        $requiresDocuments = $settings->activeForm && FormSchema::requiresDocumentProcessing($settings->activeForm->fields);
        $ownsEligibleProduct = $machines->isNotEmpty()
            || (!$account && Eligibility::ownership($actor->id, $program['products']));

        return view('reseller.application', [
            'application' => $application, 'account' => $account, 'settings' => $settings,
            'canApply' => $canApply,
            'machines' => $machines,
            'minimum' => $minimum,
            'ownsEligibleProduct' => $ownsEligibleProduct,
            'ownsActiveEligibleService' => $machines->isNotEmpty()
                || ($ownsEligibleProduct && Eligibility::ownership($actor->id, $program['products'], active: true)),
            'eligibleToJoin' => $eligibleToJoin,
            'requiresDocuments' => $requiresDocuments,
            'canSubmit' => $eligibleToJoin && !$requiresDocuments && $this->queueToken !== null,
            'publicProducts' => Eligibility::publicProducts($program['products']),
            'history' => $owned->latest('id')->paginate(10, pageName: 'resellerHistory'),
        ])->layoutData(['sidebar' => true, 'title' => __('reseller.title')]);
    }
}
