<?php

namespace Paymenter\Extensions\Others\KYC\Services;

use App\Helpers\ExtensionHelper;
use App\Jobs\Server\CreateJob;
use App\Models\Extension as ExtensionModel;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\KYC\Models\AuditLog;
use Paymenter\Extensions\Others\KYC\Models\Document;
use Paymenter\Extensions\Others\KYC\Models\Hold;
use Paymenter\Extensions\Others\KYC\Models\Suspension;
use Paymenter\Extensions\Others\KYC\Models\Verification;

class KycService
{
    public const CLEARED = ['approved', 'waived'];

    public const DOC_TYPES = ['front', 'back', 'id_front', 'id_back', 'address_proof', 'selfie', 'other'];

    /** Accepted identity documents - the customer picks exactly ONE. */
    public const KINDS = ['aadhaar', 'pan', 'driving_licence', 'passport'];

    /** Kinds where the back side is optional (old PAN cards have a blank back). */
    public const BACK_OPTIONAL = ['pan'];

    protected static ?array $cfg = null;

    // ------------------------------------------------------------------ staff permissions
    /** Staff permission check that also honours the "*" (full access) role, which Gate does not apply to extension permissions. */
    public static function staffCan(?User $user, string $permission): bool
    {
        if (!$user || !$user->role_id) {
            return false;
        }
        try {
            if ($user->can($permission)) {
                return true;
            }
        } catch (\Throwable) {
        }
        try {
            $perms = \App\Models\Role::find($user->role_id)?->permissions ?? [];
            if (!is_array($perms)) {
                $perms = (array) json_decode((string) $perms, true);
            }

            return in_array('*', $perms, true) || in_array($permission, $perms, true) || in_array('admin.kyc.*', $perms, true);
        } catch (\Throwable) {
            return false;
        }
    }

    // ------------------------------------------------------------------ config
    public static function cfg(string $key, $default = null)
    {
        if (self::$cfg === null) {
            try {
                $e = ExtensionModel::where('extension', 'KYC')->first();
                self::$cfg = $e ? $e->settings->pluck('value', 'key')->toArray() : [];
            } catch (\Throwable) {
                self::$cfg = [];
            }
        }
        $v = self::$cfg[$key] ?? null;

        return ($v === null || $v === '') ? $default : $v;
    }

    public static function flag(string $key, bool $default = false): bool
    {
        return filter_var(self::cfg($key, $default ? 'yes' : 'no'), FILTER_VALIDATE_BOOLEAN);
    }

    /** Master switch (setting "kyc_enabled", default yes). When off nothing is enforced; stored data stays untouched. */
    public static function enabled(): bool
    {
        return self::flag('kyc_enabled', true);
    }

    /** Called after settings were saved from the admin settings page. */
    public static function resetConfigCache(): void
    {
        self::$cfg = null;
        self::$scopeCache = null;
        self::$cartMemo = null;
    }

    protected static function meta(string $key)
    {
        try {
            return DB::table('kyc_meta')->where('key', $key)->value('value');
        } catch (\Throwable) {
            return null;
        }
    }


    // ------------------------------------------------------------------ scope: which products need KYC
    protected static ?array $scopeCache = null;

    protected static array $productCat = [];

    protected static ?array $cartMemo = null;

    /** all | only | except */
    public static function scopeMode(): string
    {
        $m = self::cfg('scope_mode');
        if ($m === null) { // old installs: "Only selected products" lived in require_mode
            $m = self::cfg('require_mode', 'all') === 'products' ? 'only' : 'all';
        }
        $m = in_array($m, ['only', 'except'], true) ? $m : 'all';
        if ($m !== 'all') {
            $sets = self::scopeSets();
            if (!$sets['products'] && !$sets['cats']) {
                return 'all'; // nothing selected => never silently switch KYC off
            }
        }

        return $m;
    }

    public static function scoped(): bool
    {
        return self::scopeMode() !== 'all';
    }

    protected static function idList(string $key): array
    {
        $out = [];
        foreach (explode(',', (string) self::cfg($key, '')) as $p) {
            $p = trim($p);
            if ($p !== '' && ctype_digit($p)) {
                $out[(int) $p] = (int) $p;
            }
        }

        return array_values($out);
    }

    /** Selected product ids + selected category ids (sub-categories included). */
    protected static function scopeSets(): array
    {
        if (self::$scopeCache !== null) {
            return self::$scopeCache;
        }
        $legacy = self::cfg('scope_mode') === null;
        $products = self::idList($legacy ? 'product_ids' : 'scope_product_ids');
        $cats = self::idList('scope_category_ids');
        if ($cats) {
            try {
                $kids = \App\Models\Category::query()->get(['id', 'parent_id'])->groupBy('parent_id');
                $queue = $cats;
                while ($queue) {
                    $id = array_pop($queue);
                    foreach ($kids[$id] ?? [] as $c) {
                        if (!in_array((int) $c->id, $cats, true)) {
                            $cats[] = (int) $c->id;
                            $queue[] = (int) $c->id;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('KYC scope: could not expand sub-categories: ' . $e->getMessage());
            }
        }

        return self::$scopeCache = ['products' => $products, 'cats' => $cats];
    }

    protected static function productMatches(int $productId): bool
    {
        $s = self::scopeSets();
        if (in_array($productId, $s['products'], true)) {
            return true;
        }
        if ($s['cats']) {
            if (!array_key_exists($productId, self::$productCat)) {
                try {
                    self::$productCat[$productId] = (int) (\App\Models\Product::where('id', $productId)->value('category_id') ?? 0);
                } catch (\Throwable) {
                    self::$productCat[$productId] = 0;
                }
            }

            return in_array(self::$productCat[$productId], $s['cats'], true);
        }

        return false;
    }

    /** Does KYC apply to this product? */
    public static function productRequiresKyc(?int $productId): bool
    {
        $mode = self::scopeMode();
        if ($mode === 'all' || !$productId) {
            return true;
        }
        $match = self::productMatches($productId);

        return $mode === 'only' ? $match : !$match;
    }

    /** Does this customer own (or wait for) a non-cancelled service whose product needs KYC? */
    public static function userHasScopedService(int $userId): bool
    {
        if (!self::scoped()) {
            return true;
        }

        return (bool) Cache::remember('kyc_scoped_svc:' . $userId, 60, function () use ($userId) {
            $ids = Service::where('user_id', $userId)->where('status', '!=', 'cancelled')->distinct()->pluck('product_id');
            foreach ($ids as $pid) {
                if (self::productRequiresKyc((int) $pid)) {
                    return true;
                }
            }

            return false;
        });
    }

    /** Product ids currently in the cart, or null when the cart cannot be read. */
    public static function cartProductIds(): ?array
    {
        if (self::$cartMemo !== null) {
            return self::$cartMemo['ids'];
        }
        $ids = null;
        try {
            $cartClass = '\\App\\Models\\Cart';
            if (class_exists($cartClass) && method_exists($cartClass, 'get')) {
                $items = $cartClass::get()?->items ?? null;
                if ($items) {
                    $found = collect($items)->map(fn ($i) => (int) ($i->product_id ?? $i->product?->id ?? 0))->filter()->unique()->values()->all();
                    $ids = $found ?: null;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('KYC scope: cart not readable: ' . $e->getMessage());
        }
        self::$cartMemo = ['ids' => $ids];

        return $ids;
    }

    /** Does the current cart contain a product that needs KYC? Unknown cart => yes (safe side). */
    public static function cartRequiresKyc(): bool
    {
        if (!self::scoped()) {
            return true;
        }
        $ids = self::cartProductIds();
        if ($ids === null) {
            return true;
        }
        foreach ($ids as $id) {
            if (self::productRequiresKyc($id)) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ state
    public static function verification(int $userId): Verification
    {
        return Verification::firstOrCreate(['user_id' => $userId], ['status' => 'unverified']);
    }

    public static function isCleared(int $userId): bool
    {
        return Verification::where('user_id', $userId)->whereIn('status', self::CLEARED)->exists();
    }

    // ------------------------------------------------------------------ mandatory KYC after login
    public static function selfieRequired(): bool
    {
        return self::flag('selfie_required', true);
    }

    public static function backRequired(string $kind): bool
    {
        return !in_array($kind, self::BACK_OPTIONAL, true);
    }

    public static function normalizeNumber(?string $n): string
    {
        return strtoupper(preg_replace('/[\s\-\/]+/', '', (string) $n));
    }

    public static function validNumber(string $kind, string $n): bool
    {
        $n = self::normalizeNumber($n);

        return (bool) match ($kind) {
            'aadhaar' => preg_match('/^[2-9][0-9]{11}$/', $n),
            'pan' => preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $n),
            'driving_licence' => preg_match('/^[A-Z0-9]{8,20}$/', $n),
            'passport' => preg_match('/^[A-Z0-9]{6,12}$/', $n),
            default => false,
        };
    }

    /**
     * Force mode: must this customer finish KYC before using the panel?
     * Staff are never forced. Customers waiting for review are let through unless "force until approved" is set.
     */
    public static function mustCompleteKyc(?User $user): bool
    {
        if (!$user || $user->role_id || !self::enabled() || !self::flag('force_login', true)) {
            return false;
        }
        $status = Verification::where('user_id', $user->id)->value('status') ?? 'unverified';
        if (in_array($status, self::CLEARED, true)) {
            return false;
        }
        if ($status === 'pending' && self::cfg('force_until', 'submitted') === 'submitted') {
            return false;
        }
        if (self::cfg('force_scope', 'all') === 'new_users') {
            $inst = self::meta('installed_at');
            if (!$inst || !$user->created_at || $user->created_at->lt(Carbon::parse($inst))) {
                return false;
            }
        }
        if (!self::userHasScopedService($user->id)) { // only some products need KYC and this customer has none of them
            return false;
        }

        return true;
    }

    /** Block mode: may this user place a new order right now? */
    public static function shouldBlockOrder(?User $user): bool
    {
        if (!$user || $user->role_id || !self::enabled()) {
            return false;
        }
        if (self::mustCompleteKyc($user)) {
            return true;
        }
        if (self::cfg('enforcement', 'block') !== 'block' || self::isCleared($user->id)) {
            return false;
        }
        // Not verified: blocked, unless only products that do not need KYC are in the cart
        return self::cartRequiresKyc();
    }

    /** Ask every existing (non-staff) customer to complete KYC and start their deadline clock. */
    public static function requestFromExisting(?int $actor = null): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $deadline = now()->addDays(max(1, (int) self::cfg('deadline_days', 7)));
        $n = 0;
        User::whereNull('role_id')->chunkById(200, function ($users) use (&$n, $deadline, $actor) {
            foreach ($users as $u) {
                if (self::isCleared($u->id) || !self::userHasScopedService($u->id)) {
                    continue;
                }
                $v = self::verification($u->id);
                if ($v->deadline_at) { // already asked
                    continue;
                }
                $v->update(['deadline_at' => $deadline, 'deadline_notified' => false]);
                self::mailUser($u, 'existing', ['deadline' => $deadline->format('d M Y')]);
                self::audit('requested', $u->id, $actor);
                $n++;
            }
        });

        return $n;
    }

    public static function shouldHold(Service $s): bool
    {
        if (!self::enabled() || self::cfg('enforcement', 'block') !== 'hold') {
            return false;
        }
        if (!$s->user_id || $s->status === 'cancelled') {
            return false;
        }
        if (self::isCleared($s->user_id)) {
            return false;
        }
        $user = $s->user;
        if (!$user || $user->role_id) { // staff are never held
            return false;
        }
        if (self::cfg('require_mode', 'all') === 'new_users') {
            $inst = self::meta('installed_at');
            if (!$inst || !$user->created_at || $user->created_at->lt(Carbon::parse($inst))) {
                return false;
            }
        }
        // Already provisioned once (hold released) => renewals are never blocked
        if (Hold::where('service_id', $s->id)->where('state', 'released')->exists()) {
            return false;
        }
        // Services created before the extension was installed are never blocked
        $installed = self::meta('installed_at');
        if ($installed && $s->created_at && $s->created_at->lt(Carbon::parse($installed))) {
            return false;
        }
        $s->loadMissing('plan');
        if (($s->plan?->type) === 'free' && !self::flag('require_free_orders', true)) {
            return false;
        }
        if (!self::productRequiresKyc((int) $s->product_id)) {
            return false;
        }

        return true;
    }

    // ------------------------------------------------------------------ holds
    public static function hold(Service $s, bool $sendNotification = true): Hold
    {
        $hold = Hold::firstOrCreate(['service_id' => $s->id], [
            'user_id' => $s->user_id, 'previous_status' => $s->status,
            'send_notification' => $sendNotification, 'state' => 'held',
        ]);
        if ($hold->wasRecentlyCreated) {
            if ($s->status !== 'pending') {
                $s->status = 'pending';
                $s->saveQuietly();
            }
            $v = self::verification($s->user_id);
            $days = (int) self::cfg('deadline_days', 7);
            $otherHeld = Hold::where('user_id', $s->user_id)->where('state', 'held')->where('id', '!=', $hold->id)->exists();
            if ($days > 0 && (!$v->deadline_at || ($v->deadline_at->isPast() && !$otherHeld))) {
                $v->deadline_at = now()->addDays($days); // fresh deadline for a fresh order
                $v->deadline_notified = false;
                $v->save();
            }
            self::audit('hold', $s->user_id, null, null, ['service_id' => $s->id]);
            self::mailUser($s->user, 'reminder', ['deadline' => $v->deadline_at?->format('d M Y') ?? '-']);
        }

        return $hold;
    }

    public static function release(Hold $hold, string $reason, ?int $actor = null): void
    {
        if ($hold->state === 'released') {
            return;
        }
        $hold->update(['state' => 'released', 'release_reason' => $reason, 'released_by' => $actor, 'released_at' => now()]);
        $s = Service::find($hold->service_id);
        if ($s && $s->status !== 'cancelled') {
            if ($s->status === 'suspended' && $hold->suspended_at) {
                $s->status = $hold->previous_status ?: 'pending';
                $s->saveQuietly();
            } elseif ($s->status === 'pending' && $hold->previous_status && $hold->previous_status !== 'pending') {
                $s->status = $hold->previous_status;
                $s->saveQuietly();
            }
            CreateJob::dispatch($s, (bool) $hold->send_notification);
        }
        self::audit('release', $hold->user_id, $actor, null, ['service_id' => $hold->service_id, 'reason' => $reason]);
    }

    /** Suspend held services in the DB only (they were never created on the server). */
    public static function suspendHeld(int $userId): void
    {
        Hold::where('user_id', $userId)->where('state', 'held')->whereNull('suspended_at')->get()->each(function ($h) {
            $s = Service::find($h->service_id);
            if ($s && $s->status !== 'cancelled') {
                $s->status = 'suspended';
                $s->saveQuietly();
                $h->update(['suspended_at' => now()]);
                self::audit('suspend', $h->user_id, null, null, ['service_id' => $h->service_id, 'reason' => 'kyc_deadline']);
            }
        });
    }

    public static function releaseAllForUser(int $userId, string $reason, ?int $actor = null): int
    {
        $holds = Hold::where('user_id', $userId)->where('state', 'held')->get();
        $holds->each(fn ($h) => self::release($h, $reason, $actor));

        return $holds->count();
    }

    // ------------------------------------------------------------------ deadline: suspend running services / restore after KYC
    protected static function serverJob(string $what, Service $s): void
    {
        $job = $what === 'suspend' ? \App\Jobs\Server\SuspendJob::class : \App\Jobs\Server\UnsuspendJob::class;
        if (class_exists($job)) {
            $job::dispatch($s);

            return;
        }
        $method = $what === 'suspend' ? 'suspendServer' : 'unsuspendServer';
        if (method_exists(ExtensionHelper::class, $method)) {
            ExtensionHelper::$method($s);
        }
    }

    /** Deadline passed: switch OFF every running service of this customer (reversible - nothing is deleted). */
    public static function suspendActiveServices(int $userId): int
    {
        $n = 0;
        Service::where('user_id', $userId)->where('status', 'active')->get()->each(function (Service $s) use (&$n, $userId) {
            if (!self::productRequiresKyc((int) $s->product_id)) {
                return;
            }
            if (Suspension::where('service_id', $s->id)->where('state', 'suspended')->exists()) {
                return;
            }
            try {
                Suspension::updateOrCreate(['service_id' => $s->id], [
                    'user_id' => $userId, 'previous_status' => $s->status, 'state' => 'suspended',
                    'suspended_at' => now(), 'restored_at' => null,
                ]);
                self::serverJob('suspend', $s);
                $s->refresh();
                if ($s->status !== 'suspended') {
                    $s->status = 'suspended';
                    $s->saveQuietly();
                }
                self::audit('suspend_service', $userId, null, null, ['service_id' => $s->id, 'reason' => 'kyc_deadline']);
                $n++;
            } catch (\Throwable $e) {
                Log::error('KYC suspend failed for service ' . $s->id . ': ' . $e->getMessage());
            }
        });

        return $n;
    }

    /** KYC cleared: switch ON exactly the services that KYC switched off. */
    public static function restoreSuspended(int $userId, ?int $actor = null): int
    {
        $n = 0;
        Suspension::where('user_id', $userId)->where('state', 'suspended')->get()->each(function (Suspension $sp) use (&$n, $userId, $actor) {
            try {
                $s = Service::find($sp->service_id);
                if ($s && $s->status === 'suspended') {
                    self::serverJob('unsuspend', $s);
                    $s->refresh();
                    if ($s->status === 'suspended') {
                        $s->status = $sp->previous_status ?: 'active';
                        $s->saveQuietly();
                    }
                    self::audit('restore_service', $userId, $actor, null, ['service_id' => $s->id]);
                    $n++;
                }
                $sp->update(['state' => 'restored', 'restored_at' => now()]);
            } catch (\Throwable $e) {
                Log::error('KYC restore failed for service ' . $sp->service_id . ': ' . $e->getMessage());
            }
        });

        return $n;
    }

    // ------------------------------------------------------------------ review actions
    public static function submit(User $user): void
    {
        $v = self::verification($user->id);
        if (!in_array($v->status, ['unverified', 'rejected'])) {
            throw new \Exception(__('kyc::messages.cannot_submit'));
        }
        if (!$v->documents()->exists()) {
            throw new \Exception(__('kyc::messages.need_doc'));
        }
        $v->update(['status' => 'pending', 'submitted_at' => now(), 'reason' => null]);
        self::audit('submit', $user->id, $user->id);
        self::staffAlert('staff', ['name' => $user->name ?? $user->email, 'email' => $user->email, 'url' => url('/admin/kyc-verifications')], $user->email);
    }

    public static function approve(Verification $v, int $actor): void
    {
        $v->update(['status' => 'approved', 'reason' => null, 'reviewed_by' => $actor, 'reviewed_at' => now()]);
        self::audit('approve', $v->user_id, $actor);
        self::releaseAllForUser($v->user_id, 'verified', $actor);
        self::restoreSuspended($v->user_id, $actor);
        self::mailUser($v->user, 'approved');
    }

    public static function reject(Verification $v, int $actor, string $reason): void
    {
        $v->update(['status' => 'rejected', 'reason' => $reason, 'reviewed_by' => $actor, 'reviewed_at' => now()]);
        self::audit('reject', $v->user_id, $actor, null, ['reason' => $reason]);
        self::mailUser($v->user, 'rejected', ['reason' => $reason]);
    }

    public static function waive(Verification $v, int $actor, string $reason): void
    {
        $v->update(['status' => 'waived', 'reason' => $reason, 'reviewed_by' => $actor, 'reviewed_at' => now()]);
        self::audit('waive', $v->user_id, $actor, null, ['reason' => $reason]);
        self::releaseAllForUser($v->user_id, 'waived', $actor);
        self::restoreSuspended($v->user_id, $actor);
    }

    /** Provision held services without changing the verification status. */
    public static function bypass(Verification $v, int $actor, string $reason): int
    {
        self::audit('bypass', $v->user_id, $actor, null, ['reason' => $reason]);

        return self::releaseAllForUser($v->user_id, 'bypass', $actor);
    }

    // ------------------------------------------------------------------ documents
    public static function storeDocument(User $user, $file, string $type): Document
    {
        $v = self::verification($user->id);
        if (!in_array($v->status, ['unverified', 'rejected'])) {
            throw new \Exception(__('kyc::messages.locked'));
        }
        if (!in_array($type, self::DOC_TYPES, true)) {
            throw new \Exception(__('kyc::messages.bad_type'));
        }
        if ($v->documents()->count() >= 10) {
            throw new \Exception(__('kyc::messages.too_many'));
        }
        $path = $file->getRealPath();
        $max = max(1, (int) self::cfg('max_file_mb', 5)) * 1048576;
        if (!$path || filesize($path) > $max) {
            throw new \Exception(__('kyc::messages.too_big'));
        }
        $bytes = file_get_contents($path);
        // Real content check (not the client supplied mime/extension)
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $map = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/webp' => ['webp'], 'application/pdf' => ['pdf']];
        $ext = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        if (!isset($map[$mime]) || !in_array($ext, $map[$mime], true)) {
            throw new \Exception(__('kyc::messages.bad_file'));
        }
        $rel = 'kyc/' . $user->id . '/' . Str::uuid() . '.enc';
        Storage::disk('local')->put($rel, Crypt::encryptString($bytes)); // private disk + encryption at rest
        $doc = Document::create([
            'verification_id' => $v->id, 'user_id' => $user->id, 'type' => $type,
            'original_name' => Str::limit(preg_replace('/[^\w.\- ]/u', '_', $file->getClientOriginalName()), 120, ''),
            'path' => $rel, 'mime' => $mime, 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
        ]);
        self::audit('upload', $user->id, $user->id, $doc->id, ['type' => $type]);

        return $doc;
    }

    /** One-shot submission: chosen ID type + details + front/back photo, then straight to review. */
    public static function submitKyc(User $user, string $kind, string $fullName, string $number, $front, $back = null, $selfie = null): void
    {
        $v = self::verification($user->id);
        if (!in_array($v->status, ['unverified', 'rejected'])) {
            throw new \Exception(__('kyc::messages.locked'));
        }
        if (!in_array($kind, self::KINDS, true) || !self::validNumber($kind, $number)) {
            throw new \Exception(__('kyc::messages.bad_number'));
        }
        if (!$front || (self::backRequired($kind) && !$back) || (self::selfieRequired() && !$selfie)) {
            throw new \Exception(__('kyc::messages.need_doc'));
        }

        // Re-submission after a rejection replaces the old photos
        $v->documents()->get()->each(fn ($d) => self::deleteDocument($d, $user->id, 'replace'));

        try {
            self::storeDocument($user, $front, 'front');
            if ($back) {
                self::storeDocument($user, $back, 'back');
            }
            if ($selfie && self::selfieRequired()) {
                self::storeDocument($user, $selfie, 'selfie');
            }
        } catch (\Throwable $e) {
            $v->documents()->get()->each(fn ($d) => self::deleteDocument($d, $user->id, 'rollback'));
            throw $e;
        }

        $v->update([
            'doc_kind' => $kind,
            'full_name' => Str::limit(trim($fullName), 150, ''),
            'doc_number' => self::normalizeNumber($number),
        ]);
        self::submit($user);
    }

    public static function readDocument(Document $doc): string
    {
        return Crypt::decryptString(Storage::disk('local')->get($doc->path));
    }

    public static function deleteDocument(Document $doc, ?int $actor, string $action = 'delete'): void
    {
        Storage::disk('local')->delete($doc->path);
        $id = $doc->id;
        $uid = $doc->user_id;
        $doc->delete();
        self::audit($action, $uid, $actor, $id);
    }

    public static function purgeUser(int $userId): void
    {
        Document::where('user_id', $userId)->get()->each(fn ($d) => self::deleteDocument($d, null, 'user_deleted'));
        Storage::disk('local')->deleteDirectory('kyc/' . $userId);
        Hold::where('user_id', $userId)->delete();
        Suspension::where('user_id', $userId)->delete();
        Verification::where('user_id', $userId)->delete();
    }

    // ------------------------------------------------------------------ audit
    public static function audit(string $action, ?int $userId, ?int $actor = null, ?int $docId = null, array $meta = []): void
    {
        try {
            AuditLog::create([
                'user_id' => $userId, 'actor_id' => $actor ?? (auth()->id()), 'action' => $action, 'document_id' => $docId,
                'ip' => request()?->ip(), 'user_agent' => Str::limit((string) request()?->userAgent(), 250, ''),
                'meta' => $meta ?: null, 'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('KYC audit failed: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ mail / alerts
    public static function defaultTemplate(string $key): array
    {
        return [
            'reminder' => ['subject' => 'Action required: complete your KYC verification',
                'body' => '<p>Hi {name},</p><p>Your order is on hold until your identity is verified. Please upload your documents here: <a href="{url}">{url}</a></p><p>Deadline: {deadline}</p>'],
            'existing' => ['subject' => 'Please complete your KYC verification',
                'body' => '<p>Hi {name},</p><p>We are verifying all customers. Please complete your KYC here: <a href="{url}">{url}</a></p><p>Please finish by <strong>{deadline}</strong>. After this date your services will be suspended and new orders blocked. They are switched back on automatically as soon as your verification is approved.</p>'],
            'approved' => ['subject' => 'Your KYC verification is approved',
                'body' => '<p>Hi {name},</p><p>Your verification was approved. Your held orders are now being provisioned.</p>'],
            'rejected' => ['subject' => 'Your KYC verification needs attention',
                'body' => '<p>Hi {name},</p><p>We could not verify your documents.</p><p>Reason: {reason}</p><p>Please upload again: <a href="{url}">{url}</a></p>'],
            'staff' => ['subject' => 'New KYC submission',
                'body' => '<p>{name} ({email}) submitted documents for review.</p><p><a href="{url}">Open KYC panel</a></p>'],
        ][$key];
    }

    protected static function render(string $key, array $vars): array
    {
        $d = self::defaultTemplate($key);
        $subject = self::cfg("tpl_{$key}_subject", $d['subject']);
        $body = self::cfg("tpl_{$key}_body", $d['body']);
        $rep = [];
        foreach ($vars as $k => $v) {
            $rep['{' . $k . '}'] = e((string) $v);
        }

        return [strtr($subject, $rep), strtr($body, $rep)];
    }

    public static function mailUser(?User $user, string $key, array $vars = []): void
    {
        if (!$user) {
            return;
        }
        $vars += ['name' => $user->name ?? $user->first_name ?? $user->email, 'url' => route('kyc.index'), 'reason' => '', 'deadline' => '-'];
        [$subject, $body] = self::render($key, $vars);
        try {
            Mail::html($body, fn ($m) => $m->to($user->email)->subject($subject));
        } catch (\Throwable $e) {
            Log::error('KYC mail failed: ' . $e->getMessage());
        }
    }

    public static function staffAlert(string $key, array $vars, ?string $about = null): void
    {
        [$subject, $body] = self::render($key, $vars + ['name' => '', 'email' => '', 'url' => '']);
        $emails = array_filter(array_map('trim', explode(',', (string) self::cfg('staff_emails', ''))));
        $staff = User::whereNotNull('role_id')->get();
        if (!$emails) {
            $emails = $staff->pluck('email')->all();
        }
        foreach ($emails as $to) {
            try {
                Mail::html($body, fn ($m) => $m->to($to)->subject($subject));
            } catch (\Throwable $e) {
                Log::error('KYC staff mail failed: ' . $e->getMessage());
            }
        }
    }

    // ------------------------------------------------------------------ scheduled work
    public static function maintenance(): void
    {
        if (!self::enabled()) { // KYC switched off: no requests, reminders or suspensions
            self::applyRetention();

            return;
        }

        // Once, right after install/upgrade: ask every existing customer to verify and start their personal deadline clock
        if (self::flag('auto_request_existing', true) && !self::meta('existing_requested_at')) {
            try {
                DB::table('kyc_meta')->updateOrInsert(['key' => 'existing_requested_at'], ['value' => now()->toDateTimeString()]);
                \Paymenter\Extensions\Others\KYC\Jobs\RequestExistingJob::dispatch(null);
            } catch (\Throwable $e) {
                Log::error('KYC auto request failed: ' . $e->getMessage());
            }
        }

        $remind = (int) self::cfg('reminder_days', 2);
        $list = Verification::whereIn('status', ['unverified', 'rejected'])->where(function ($q) {
            $q->whereNotNull('deadline_at')->orWhereIn('user_id', Hold::where('state', 'held')->select('user_id'));
        })->get();

        foreach ($list as $v) {
            $hasHold = Hold::where('user_id', $v->user_id)->where('state', 'held')->exists();
            $expired = $v->deadline_at && $v->deadline_at->isPast();
            if ($expired && !$v->deadline_notified) {
                $suspend = self::cfg('deadline_action', 'suspend') === 'suspend';
                $count = 0;
                if ($hasHold) { // held orders: alert staff + keep them suspended
                    self::staffAlert('staff', ['name' => $v->user?->email, 'email' => $v->user?->email, 'url' => url('/admin/kyc-verifications')]);
                    if ($suspend) {
                        self::suspendHeld($v->user_id);
                    }
                }
                if ($suspend && $v->user && !$v->user->role_id) { // running services of customers who ignored KYC
                    $count = self::suspendActiveServices($v->user_id);
                }
                $v->update(['deadline_notified' => true]);
                self::audit('deadline_passed', $v->user_id, null, null, ['suspended_services' => $count]);
            }
            if ($remind > 0 && !$expired && (!$v->last_reminder_at || $v->last_reminder_at->lte(now()->subDays($remind)))) {
                self::mailUser($v->user, $hasHold ? 'reminder' : 'existing', ['deadline' => $v->deadline_at?->format('d M Y') ?? '-']);
                $v->update(['last_reminder_at' => now(), 'reminders_sent' => $v->reminders_sent + 1]);
            }
        }

        self::applyRetention();
    }

    /** Auto-delete reviewed documents after the retention period (runs even while KYC enforcement is switched off). */
    protected static function applyRetention(): void
    {
        $days = (int) self::cfg('retention_days', 0);
        if ($days > 0) {
            Verification::whereIn('status', ['approved', 'waived', 'rejected'])
                ->where('reviewed_at', '<=', now()->subDays($days))->get()
                ->each(fn ($v) => $v->documents->each(fn ($d) => self::deleteDocument($d, null, 'auto_delete')));
        }
    }
}
