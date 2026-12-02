<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Paymenter\Extensions\Servers\VirtPanel\Models\Share;
use Paymenter\Extensions\Servers\VirtPanel\Services\ShareService;
use Throwable;

/**
 * Owner-only page: invite other users to this VPS and choose, with one tick per
 * feature, what each of them may do. Shared users never reach this page.
 */
class Access extends Component
{
    use Concerns\ThrottlesActions;

    protected const OWNER_ONLY = true;

    public string $email = '';

    /** Invite form: permission key => ticked. */
    public array $perms = [];

    /** Existing shares: share id => [permission key => ticked]. */
    public array $editPerms = [];

    public function mount(Service $service): void
    {
        parent::mount($service);

        if (!$this->server->cluster->feature('sharing')) {
            abort(404);
        }

        // Start with the harmless features ticked; the sensitive ones are a deliberate choice.
        foreach (ShareService::allKeys() as $key) {
            $this->perms[$key] = in_array($key, ['graphs', 'traffic', 'tasks'], true);
        }

        $this->loadEdit();
    }

    private function loadEdit(): void
    {
        $this->editPerms = ShareService::forServer($this->server)
            ->mapWithKeys(fn (Share $share) => [
                $share->id => collect(ShareService::allKeys())
                    ->mapWithKeys(fn ($key) => [$key => in_array($key, (array) $share->permissions, true)])
                    ->all(),
            ])
            ->all();
    }

    private function ticked(array $map): array
    {
        return collect($map)->filter(fn ($on) => (bool) $on)->keys()->map('strval')->all();
    }

    private function share(int $shareId): Share
    {
        // Scoped to this server: an id from another server's page can never be touched here.
        return Share::query()->where('server_id', $this->server->id)->findOrFail($shareId);
    }

    public function invite(): void
    {
        $this->requireOwner();
        $this->throttle('share-invite', 10, 3600);

        $this->validate(['email' => ['required', 'email', 'max:190']]);

        try {
            (new ShareService)->invite($this->server, $this->service->user, $this->email, $this->ticked($this->perms));
        } catch (DisplayException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->fail($e, 'send the invitation');

            return;
        }

        $this->email = '';
        $this->loadEdit();

        $this->notify(__('virtpanel::manage.share_invited'));
    }

    public function savePermissions(int $shareId): void
    {
        $this->requireOwner();
        $this->throttle('share-save', 20, 300);

        (new ShareService)->updatePermissions($this->share($shareId), $this->ticked($this->editPerms[$shareId] ?? []));

        $this->loadEdit();
        $this->notify(__('virtpanel::manage.share_saved'));
    }

    public function resend(int $shareId): void
    {
        $this->requireOwner();
        $this->throttle('share-resend', 5, 3600);

        try {
            (new ShareService)->resend($this->share($shareId), $this->service->user);
        } catch (Throwable $e) {
            $this->fail($e, 'resend the invitation');

            return;
        }

        $this->notify(__('virtpanel::manage.share_resent'));
    }

    public function revoke(int $shareId): void
    {
        $this->requireOwner();

        (new ShareService)->revoke($this->share($shareId));

        $this->loadEdit();
        $this->notify(__('virtpanel::manage.share_revoked'));
    }

    public function render()
    {
        return $this->page('access', __('virtpanel::virtpanel.access'))->with([
            'shares' => ShareService::forServer($this->server),
            'permissionMeta' => ShareService::PERMISSIONS,
            'sharedUrl' => route('virtpanel.shared'),
        ]);
    }
}
