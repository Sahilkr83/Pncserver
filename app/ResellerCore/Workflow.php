<?php

namespace App\ResellerCore;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class Workflow
{
    private const REVIEW_ACTIONS = [
        'start_review' => [['pending'], 'under_review'],
        'request_information' => [['pending', 'under_review'], 'needs_information'],
        'approve' => [['pending', 'under_review'], 'approved'],
        'reject' => [Application::OPEN, 'rejected'],
        'note' => [Application::STATUSES, null],
    ];

    public static function canApply(?Application $latest, array $config): bool
    {
        return (bool) $config['enabled']
            && (!$latest || $latest->status === 'withdrawn' || (
                $latest->status === 'rejected' && $config['reapply']
                && $latest->updated_at->copy()->addDays($config['wait_days'])->isPast()
            ));
    }

    public static function submitFromQueue(User $actor, ApplicationQueue $queue, ?string $token, array $data): Application
    {
        $application = self::submit($actor, $data, function () use ($queue, $actor, $token): void {
            $queue->requireSession($actor->id, $token);
            ApplicationDraft::where('user_id', $actor->id)->delete();
        });
        try {
            $queue->leave($actor->id, $token);
        } catch (ValidationException) {
            // The application is already committed. The abandoned session will expire.
        }

        return $application;
    }

    public static function submit(User $actor, array $data, ?\Closure $beforePersist = null): Application
    {
        $data = Validator::make($data, [
            'form_version' => ['required', 'integer', 'min:1'],
            'terms_version' => ['required', 'integer', 'min:1'],
            'settings_revision' => ['required', 'integer', 'min:1'],
            'service_id' => ['required', 'integer', 'min:1'],
            'accepted' => ['accepted'],
            'answers' => ['sometimes', 'array'],
        ])->validate();

        return DB::transaction(function () use ($actor, $data, $beforePersist) {
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $settings = Settings::query()->lockForUpdate()->findOrFail(1);
            $config = $settings->configuration;
            $latest = Application::where('user_id', $actor->id)->latest('id')->first();
            if (!self::canApply($latest, $config) || Account::where('user_id', $actor->id)->exists()) {
                self::invalid('application', __('reseller.errors.cannot_apply'));
            }
            if ($settings->active_form_id !== (int) $data['form_version']
                || $settings->terms_version !== (int) $data['terms_version']
                || $settings->revision !== (int) $data['settings_revision']) {
                self::invalid('application', __('reseller.errors.stale'));
            }
            $form = $settings->activeForm()->firstOrFail();
            if (FormSchema::requiresDocumentProcessing($form->fields)) {
                self::invalid('application', __('reseller.queue.documents_unavailable'));
            }
            $answers = FormSchema::answers($form->fields, $data['answers'] ?? []);
            $machine = Eligibility::lockEligible($actor->id, (int) $data['service_id'], $config['products'], Eligibility::minimum($config));
            if (!$machine) {
                self::invalid('service_id', __('reseller.errors.ineligible'));
            }
            $beforePersist?->__invoke();
            $application = new Application;
            $application->forceFill([
                'reference' => (string) Str::ulid(),
                'user_id' => $actor->id,
                'open_user_id' => $actor->id,
                'service_id' => $machine->id,
                'machine_label' => $machine->baseLabel,
                'form_version_id' => $form->id,
                'status' => 'pending',
                'funding_minor' => $config['funding_minor'],
                'terms_version' => $settings->terms_version,
                'terms' => $config['terms'],
                'business_name' => isset($answers[FormSchema::BUSINESS_NAME]) && is_string($answers[FormSchema::BUSINESS_NAME])
                    ? Str::limit($answers[FormSchema::BUSINESS_NAME], 240) : null,
                'answers' => $answers,
            ])->saveOrFail();
            Activity::record($actor, 'submitted', $application, customerVisible: true);
            self::notify($config, $actor, 'submitted');
            return $application;
        }, 3);
    }

    public static function customerAction(User $actor, string $reference, string $action, ?string $message): void
    {
        DB::transaction(function () use ($actor, $reference, $action, $message) {
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $application = Application::where('user_id', $actor->id)->where('reference', $reference)->lockForUpdate()->firstOrFail();
            $next = match (true) {
                $action === 'withdrawn' && in_array($application->status, Application::OPEN, true) => 'withdrawn',
                $action === 'responded' && $application->status === 'needs_information' => 'under_review',
                default => self::invalid('application', __('reseller.errors.transition')),
            };
            $application->status = $next;
            $application->open_user_id = $next === 'withdrawn' ? null : $actor->id;
            $application->saveOrFail();
            Activity::record($actor, $action, $application, self::message($message, $action === 'responded'), true);
        }, 3);
    }

    public static function review(User $actor, Application $record, string $action, ?string $message = null): void
    {
        $decision = in_array($action, ['approve', 'reject'], true);
        abort_unless($actor->hasPermission('admin.reseller.applications.view')
            && $actor->hasPermission('admin.reseller.applications.' . ($decision ? 'decide' : 'review')), 403);
        abort_unless(isset(self::REVIEW_ACTIONS[$action]), 404);
        $message = self::message($message, in_array($action, ['reject', 'request_information', 'note'], true));
        DB::transaction(function () use ($actor, $record, $action, $message) {
            $customer = User::whereKey($record->user_id)->lockForUpdate()->firstOrFail();
            $application = Application::whereKey($record->id)->lockForUpdate()->firstOrFail();
            [$allowed, $next] = self::REVIEW_ACTIONS[$action];
            if (!in_array($application->status, $allowed, true)) {
                self::invalid('application', __('reseller.errors.transition'));
            }
            $config = Settings::query()->lockForUpdate()->findOrFail(1)->configuration;
            if ($action === 'approve') {
                if (!Eligibility::lockEligible($application->user_id, $application->service_id, $config['products'], Eligibility::minimum($config))) {
                    self::invalid('application', __('reseller.errors.ineligible'));
                }
                if (Account::where('user_id', $application->user_id)->exists()) {
                    self::invalid('application', __('reseller.errors.transition'));
                }

                (new Account)->forceFill([
                    'reference' => (string) Str::ulid(),
                    'user_id' => $application->user_id,
                    'application_id' => $application->id,
                    'status' => 'pending_activation',
                    'funding_minor' => $application->funding_minor,
                ])->saveOrFail();
            }
            if ($next !== null) {
                $application->status = $next;
                $application->reviewer_id = $actor->id;
                $application->open_user_id = in_array($next, Application::OPEN, true) ? $application->user_id : null;
                $application->saveOrFail();
            }
            $event = match ($action) {
                'start_review' => 'review_started',
                'request_information' => 'information_requested',
                'approve' => 'approved',
                'reject' => 'rejected',
                'note' => 'internal_note',
            };
            Activity::record($actor, $event, $application, $message, $action !== 'note');
            if (in_array($event, ['information_requested', 'approved', 'rejected'], true)) {
                self::notify($config, $customer, $event);
            }
        }, 3);
    }

    public static function manageAccount(User $actor, Account $record, string $action, ?string $reason): void
    {
        abort_unless($actor->hasPermission('admin.reseller.accounts.manage'), 403);
        $reason = self::message($reason, true);
        DB::transaction(function () use ($actor, $record, $action, $reason) {
            $account = Account::whereKey($record->id)->lockForUpdate()->firstOrFail();
            $account->status = match (true) {
                $action === 'suspended' && in_array($account->status, ['active', 'pending_activation'], true) => 'suspended',
                $action === 'reinstated' && $account->status === 'suspended' => $account->activated_at ? 'active' : 'pending_activation',
                default => self::invalid('application', __('reseller.errors.transition')),
            };
            $account->saveOrFail();
            Activity::record($actor, $action, $account->application, $reason, true);
            self::notify(Settings::findOrFail(1)->configuration, $account->user, $action);
        }, 3);
    }

    private static function notify(array $config, User $customer, string $event): void
    {
        DB::afterCommit(function () use ($config, $customer, $event) {
            $deliver = static function (User $recipient, bool $admin = false) use ($event): void {
                try {
                    Notification::route('mail', $recipient->email)->notify(new StatusNotification($event, $admin));
                } catch (Throwable $exception) {
                    report($exception);
                }
            };
            if ($config['notify_customer']) {
                $deliver($customer);
            }
            if ($event === 'submitted' && $config['notify_admins']) {
                foreach (User::with('role')->whereKey($config['recipients'])->get() as $recipient) {
                    if ($recipient->hasPermission('admin.reseller.applications.view')) {
                        $deliver($recipient, true);
                    }
                }
            }
        });
    }

    private static function message(?string $message, bool $required): ?string
    {
        $message = $message === null ? null : trim($message);
        if (($required && !$message) || mb_strlen($message ?? '') > 4000) {
            self::invalid('message', __('reseller.errors.message'));
        }

        return $message;
    }

    private static function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
