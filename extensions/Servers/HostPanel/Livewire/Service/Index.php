<?php

namespace Paymenter\Extensions\Servers\HostPanel\Livewire\Service;

use App\Livewire\Component;
use App\Models\Service;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Servers\HostPanel\HostPanel;
use Paymenter\Extensions\Servers\HostPanel\Services\AgentClient;
use Paymenter\Extensions\Servers\HostPanel\Services\AgentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class Index extends Component
{
    use WithFileUploads;

    private const TABS = ['overview', 'files', 'databases', 'domains', 'dns', 'ssl', 'email', 'backups', 'security', 'sftp', 'logs', 'apps', 'sites', 'php', 'cron', 'activity'];

    /** Tabs that need agent 1.2 or newer. */
    private const NEW_TABS = ['dns', 'ssl', 'security', 'logs', 'activity', 'apps', 'sftp', 'sites'];

    private const CRON_PRESETS = [
        '5min' => '*/5 * * * *',
        '15min' => '*/15 * * * *',
        '30min' => '*/30 * * * *',
        'hourly' => '0 * * * *',
        'daily' => '0 3 * * *',
        'weekly' => '0 3 * * 0',
        'monthly' => '0 3 1 * *',
    ];

    private const EDITABLE_MAX = 1048576; // 1 MB

    #[Locked]
    public int $serviceId;

    #[Locked]
    public string $tab = 'overview';

    // --- files
    #[Locked]
    public string $path = '';

    #[Locked]
    public array $entries = [];

    #[Locked]
    public ?string $editPath = null;

    public string $editContent = '';

    public string $newName = '';

    /** @var array<int, mixed> */
    public array $uploads = [];

    /** @var array<int, string> names ticked in the file list */
    public array $selected = [];

    public string $destPath = '';

    public string $zipName = 'archive.zip';

    public string $searchQ = '';

    public string $searchContent = '';

    public string $searchType = 'any';

    #[Locked]
    public ?array $searchResults = null;

    #[Locked]
    public bool $showTrash = false;

    #[Locked]
    public array $trashItems = [];

    // --- data per tab
    #[Locked]
    public array $usage = [];

    #[Locked]
    public array $caps = [];

    #[Locked]
    public array $databases = [];

    #[Locked]
    public array $domains = [];

    #[Locked]
    public array $mailboxes = [];

    #[Locked]
    public array $backups = [];

    #[Locked]
    public array $backupInfo = [];

    #[Locked]
    public array $dbUsers = [];

    #[Locked]
    public int $dbLimitMb = 0;

    #[Locked]
    public array $dbUserMeta = [];

    #[Locked]
    public array $domainCheck = [];

    #[Locked]
    public array $verifyInfo = [];

    #[Locked]
    public array $sslInfo = [];

    #[Locked]
    public array $sslDiag = [];

    #[Locked]
    public array $dnsInfo = [];

    #[Locked]
    public ?string $dnsZone = null;

    #[Locked]
    public array $dnsRecords = [];

    #[Locked]
    public array $dnsHistory = [];

    #[Locked]
    public ?string $dnsExport = null;

    #[Locked]
    public array $dnsMail = [];

    #[Locked]
    public array $dnsProp = [];

    #[Locked]
    public ?string $dnsEditId = null;

    #[Locked]
    public array $forwards = [];

    #[Locked]
    public array $mailUsage = [];

    #[Locked]
    public array $mailLogLines = [];

    #[Locked]
    public array $protRules = [];

    #[Locked]
    public array $logList = [];

    #[Locked]
    public ?array $logOpen = null;

    #[Locked]
    public array $logLines = [];

    #[Locked]
    public array $stats = [];

    #[Locked]
    public array $uptimeRows = [];

    #[Locked]
    public array $remoteBackups = [];

    #[Locked]
    public array $gitInfo = [];

    #[Locked]
    public array $sftpInfo = [];

    #[Locked]
    public array $sitesInfo = [];

    #[Locked]
    public ?array $siteResult = null;

    #[Locked]
    public array $malwareInfo = [];

    #[Locked]
    public array $siteReport = [];

    #[Locked]
    public array $mailQueue = [];

    #[Locked]
    public array $mailRate = [];

    #[Locked]
    public array $sftpLogLines = [];

    #[Locked]
    public ?string $sfKeyFor = null;

    #[Locked]
    public array $dkimInfo = [];

    #[Locked]
    public ?string $rulesFor = null;

    #[Locked]
    public array $appsInfo = [];

    #[Locked]
    public ?string $appEnvFor = null;

    #[Locked]
    public ?string $appLogFor = null;

    #[Locked]
    public array $appLogLines = [];

    #[Locked]
    public ?array $appResult = null;

    #[Locked]
    public ?string $appLog = null;

    #[Locked]
    public array $domainUsage = [];

    #[Locked]
    public array $usageHistory = [];

    #[Locked]
    public array $historyItems = [];

    #[Locked]
    public ?string $browseBackup = null;

    #[Locked]
    public string $browsePath = '';

    #[Locked]
    public array $browseEntries = [];

    #[Locked]
    public bool $backupRunning = false;

    #[Locked]
    public array $phpInfo = [];

    #[Locked]
    public array $cronJobs = [];

    #[Locked]
    public array $cronMeta = [];

    /** The domain whose redirect / error-page panel is open (set only from the agent's own list). */
    #[Locked]
    public ?string $manageDomain = null;

    // --- forms
    public string $dbuLabel = '';

    public string $dbuPassword = '';

    public string $dbuHost = 'localhost';

    public string $grantUser = '';

    public string $grantDb = '';

    public string $grantPreset = 'readwrite';

    public string $importDb = '';

    public string $importPath = '';

    public string $aliasName = '';

    public string $aliasTarget = '';

    public string $newDocroot = '';

    public bool $secAutoindex = false;

    public bool $secHotlink = false;

    public string $secHotlinkAllowed = '';

    public string $secIpAllow = '';

    public string $secIpDeny = '';

    public string $dnsType = 'A';

    public string $dnsName = '@';

    public string $dnsTtl = '3600';

    public string $dnsValue = '';

    public string $dnsPriority = '';

    public string $dnsImportText = '';

    public bool $dnsImportReplace = false;

    public string $dnsPropName = '@';

    public string $sslDomain = '';

    public string $sslCert = '';

    public string $sslKey = '';

    public string $sslChain = '';

    public string $fwdLocal = '';

    public string $fwdDomain = '';

    public string $fwdTo = '';

    public string $catchDomain = '';

    public string $catchTo = '';

    public bool $includeMail = true;

    public string $schFreq = 'off';

    public string $schHour = '3';

    public string $schWeekday = '0';

    public string $schKeep = '3';

    public bool $schMail = true;

    /** @var array<int, string> */
    public array $browseSelected = [];

    public bool $restoreOverwrite = false;

    public string $protDomain = '';

    public string $protPath = '';

    public string $protUser = '';

    public string $protPass = '';

    public string $logFilter = '';

    public string $statsDomain = '';

    public string $statsDays = '30';

    public string $envText = '';

    public string $historyKind = '';

    public string $wpDomain = '';

    public string $wpSubdir = '';

    public string $wpTitle = '';

    public string $wpUser = 'admin';

    public string $wpPass = '';

    public string $wpEmail = '';

    public bool $wpPublic = true;

    public string $gitUrl = '';

    public string $gitBranch = 'main';

    public string $gitPath = '';

    public bool $gitComposer = false;

    public string $compPath = '';

    public string $gitToken = '';

    public string $stgSource = '';

    public string $stgDomain = '';

    public string $stgSub = 'staging';

    public bool $stgProtect = true;

    public string $migArchive = '';

    public string $migDest = '';

    public string $migSql = '';

    public string $migDb = '';

    public string $migOldUrl = '';

    public string $migNewUrl = '';

    public string $sfLabel = '';

    public string $sfPath = '';

    public bool $sfReadonly = false;

    public string $sfPassword = '';

    public string $sfKeyText = '';

    /** @var array<int, array<string, string>> */
    public array $ruleRows = [];

    public bool $arOn = false;

    public string $arSubject = '';

    public string $arBody = '';

    public string $arDays = '1';

    public string $arStart = '';

    public string $arEnd = '';

    public string $gitUser = '';

    public string $appName = '';

    public string $appRuntime = 'node';

    public string $appDir = '';

    public string $appScript = '';

    public string $appModule = '';

    public string $appArgs = '';

    public string $appDomain = '';

    public string $appEnvText = '';

    /** @var array<int, array<string, mixed>> */
    public array $webRedirects = [];

    /** @var array<int, array<string, string>> */
    public array $webMime = [];

    public bool $hdFrame = false;

    public bool $hdNosniff = false;

    public bool $hdReferrer = false;

    public bool $hdHsts = false;

    public string $webCacheDays = '0';

    public bool $maintOn = false;

    public string $maintMsg = '';

    public string $maintAllow = '';

    public bool $wildcardOn = false;

    public string $dphpMem = '';

    public string $dphpUpload = '';

    public string $dphpPost = '';

    public string $dphpExec = '';

    public string $dphpVars = '';

    public string $dbName = '';

    public string $dbPassword = '';

    public string $domainName = '';

    public string $domainRoot = '';

    public string $mailLocal = '';

    public string $mailDomain = '';

    public string $mailPassword = '';

    public string $subLabel = '';

    public string $subParent = '';

    public string $subRoot = '';

    public string $redirectUrl = '';

    public string $redirectCode = '301';

    public bool $redirectKeep = true;

    public string $err403 = '';

    public string $err404 = '';

    public string $err500 = '';

    public bool $errCreate = true;

    public string $phpVersion = '';

    public string $phpMemory = '';

    public string $phpUpload = '';

    public string $phpPost = '';

    public string $phpExec = '';

    public string $phpVars = '';

    public string $cronPreset = 'hourly';

    public string $cronCustom = '';

    public string $cronType = 'php';

    public string $cronTarget = '';

    public string $cronArgs = '';

    // --- feedback
    #[Locked]
    public ?string $flash = null;

    #[Locked]
    public ?string $error = null;

    /** One-time secret (new DB password) with a label, shown once. */
    #[Locked]
    public ?string $secret = null;

    #[Locked]
    public ?string $secretLabel = null;

    public function mount(Service $service): void
    {
        if ($service->user_id !== auth()->id() || $service->product?->server?->extension !== 'HostPanel') {
            abort(404);
        }
        if (HostPanel::accountFor($service) === null) {
            abort(404);
        }

        $this->serviceId = $service->id;
        $this->loadTab();
    }

    // ------------------------------------------------------------- plumbing
    private function service(): Service
    {
        $service = Service::with('product.server', 'properties')->findOrFail($this->serviceId);

        if ($service->user_id !== auth()->id()) {
            abort(404);
        }

        return $service;
    }

    private function active(): bool
    {
        return $this->service()->status === Service::STATUS_ACTIVE;
    }

    /**
     * Call the agent for THIS service's account. The account name is never taken
     * from the browser.
     *
     * @throws AgentException
     */
    private function agent(string $path, array $data = [], int $timeout = 30): array
    {
        $service = $this->service();
        if ($service->status !== Service::STATUS_ACTIVE) {
            throw new AgentException('Your hosting service is not active.');
        }
        $user = HostPanel::accountFor($service);
        if ($user === null) {
            throw new AgentException('This service has no hosting account yet.');
        }

        return AgentClient::forService($service)->call($path, ['user' => $user] + $data, $timeout);
    }

    private function throttle(string $what, int $max = 60): void
    {
        $key = 'hostpanel:' . $what . ':' . $this->serviceId;
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new AgentException('Too many requests. Please wait a minute and try again.');
        }
        RateLimiter::hit($key, 60);
    }

    /**
     * Run an action; turn failures into an inline message (some themes do not
     * show Livewire toasts).
     */
    private function act(callable $fn, string $bucket = 'act', int $max = 60): mixed
    {
        $this->flash = null;
        $this->error = null;

        try {
            $this->throttle($bucket, $max);

            return $fn();
        } catch (AgentException $e) {
            $this->error = $e->getMessage();
        } catch (ValidationException $e) {
            $this->error = (string) collect($e->errors())->flatten()->first();
        } catch (Throwable $e) {
            report($e);
            $this->error = 'Something went wrong. Please try again.';
        }

        return null;
    }

    private function join(string $dir, string $name): string
    {
        return ltrim($dir === '' ? $name : rtrim($dir, '/') . '/' . $name, '/');
    }

    private function cleanName(string $name): string
    {
        $name = trim(str_replace(['\\', '/', "\0"], '', $name));
        if ($name === '' || $name === '.' || $name === '..') {
            throw new AgentException('Please enter a valid name.');
        }

        return $name;
    }

    /** @return array<int, string> */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $text) ?: []), fn ($x) => $x !== ''));
    }

    /** Names ticked in the list that really exist in the current folder. */
    private function pickedNames(): array
    {
        $known = array_column($this->entries, 'name');
        $names = array_values(array_unique(array_filter($this->selected, fn ($n) => is_string($n) && in_array($n, $known, true))));
        if ($names === []) {
            throw new AgentException('Tick one or more files or folders first.');
        }

        return $names;
    }

    private function needNewAgent(int $api = 2): void
    {
        if ($this->caps === []) {
            $this->caps = $this->capabilities();
        }
        if ((int) ($this->caps['api'] ?? 1) < $api) {
            throw new AgentException('This feature needs a newer HostPanel agent on the hosting server (' . ($api >= 9 ? '1.9.0' : ($api >= 7 ? '1.7.0' : ($api >= 3 ? '1.3.0' : '1.2.0'))) . '). Please ask your provider to update it.');
        }
    }

    // ------------------------------------------------------------------ tabs
    public function setTab(string $tab): void
    {
        if (!in_array($tab, self::TABS, true)) {
            return;
        }

        $this->tab = $tab;
        $this->flash = $this->error = $this->secret = $this->secretLabel = null;
        $this->editPath = null;
        $this->manageDomain = null;
        $this->selected = [];
        $this->searchResults = null;
        $this->showTrash = false;
        $this->dnsExport = null;
        $this->logOpen = null;
        $this->browseBackup = null;
        $this->loadTab();
    }

    public function refresh(): void
    {
        $this->flash = $this->error = null;
        $this->loadTab();
    }

    private function loadTab(): void
    {
        $this->act(function () {
            if (in_array($this->tab, self::NEW_TABS, true)) {
                $this->needNewAgent(['apps' => 3, 'sftp' => 7, 'sites' => 9][$this->tab] ?? 2);
            }
            match ($this->tab) {
                'overview' => $this->loadOverview(),
                'files' => $this->loadFiles(),
                'databases' => $this->loadDatabases(),
                'domains' => $this->loadDomains(),
                'dns' => $this->loadDns(),
                'ssl' => $this->loadSsl(),
                'php' => $this->loadPhp(),
                'cron' => $this->loadCron(),
                'email' => $this->loadEmail(),
                'backups' => $this->loadBackups(),
                'security' => $this->loadSecurity(),
                'logs' => $this->loadLogs(),
                'sftp' => $this->loadSftp(),
                'sites' => $this->loadSites(),
                'apps' => $this->loadApps(),
                'activity' => $this->loadActivity(),
            };
        }, 'load', 120);
    }

    private function loadOverview(): void
    {
        $this->usage = $this->agent('/v1/accounts/usage');
        $this->caps = $this->capabilities();
        $this->sslInfo = $this->usageHistory = $this->backupInfo = [];
        if ((int) ($this->caps['api'] ?? 1) >= 2) {
            try {
                $this->sslInfo = $this->agent('/v1/ssl/status');
                $this->usageHistory = $this->agent('/v1/accounts/history')['days'] ?? [];
                $this->backupInfo = $this->agent('/v1/backups/list');
            } catch (AgentException) {
                // The overview still works without the extras.
            }
        }
    }

    private function capabilities(): array
    {
        $service = $this->service();

        return AgentClient::forService($service)->call('/v1/health');
    }

    // ----------------------------------------------------------------- files
    private function loadFiles(?string $path = null): void
    {
        $data = $this->agent('/v1/files/list', ['path' => $path ?? $this->path]);
        $this->path = (string) ($data['path'] ?? '');
        $this->entries = $data['entries'] ?? [];
    }

    public function openDir(string $path): void
    {
        $this->editPath = null;
        $this->act(fn () => $this->loadFiles($path));
    }

    public function openChild(string $name): void
    {
        $this->openDir($this->join($this->path, $name));
    }

    public function goUp(): void
    {
        $parent = str_contains($this->path, '/') ? Str::beforeLast($this->path, '/') : '';
        $this->openDir($parent);
    }

    public function editFile(string $name): void
    {
        $this->act(function () use ($name) {
            $entry = collect($this->entries)->firstWhere('name', $name);
            if (!$entry || $entry['type'] !== 'file') {
                throw new AgentException('File not found.');
            }
            if ($entry['size'] > self::EDITABLE_MAX) {
                throw new AgentException('That file is too large to edit here (max 1 MB). Download it instead.');
            }
            $data = $this->agent('/v1/files/read', ['path' => $this->join($this->path, $name)]);
            $text = base64_decode((string) ($data['content'] ?? ''), true);
            if ($text === false || !mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
                throw new AgentException('That looks like a binary file, so it cannot be edited as text. Download it instead.');
            }
            $this->editPath = $this->join($this->path, $name);
            $this->editContent = $text;
        });
    }

    public function saveFile(): void
    {
        $this->act(function () {
            if ($this->editPath === null) {
                return;
            }
            $this->agent('/v1/files/write', [
                'path' => $this->editPath,
                'content' => base64_encode($this->editContent),
            ], 60);
            $this->flash = 'Saved ' . basename($this->editPath) . '.';
            $this->loadFiles();
        });
    }

    public function cancelEdit(): void
    {
        $this->editPath = null;
        $this->editContent = '';
    }

    public function downloadFile(string $name): ?StreamedResponse
    {
        $bytes = $this->act(function () use ($name) {
            $data = $this->agent('/v1/files/read', ['path' => $this->join($this->path, $this->cleanName($name))], 120);

            return base64_decode((string) ($data['content'] ?? ''), true);
        }, 'download', 30);

        if (!is_string($bytes)) {
            return null;
        }

        return response()->streamDownload(function () use ($bytes) {
            echo $bytes;
        }, basename($name));
    }

    public function makeFolder(): void
    {
        $this->act(function () {
            $name = $this->cleanName($this->newName);
            $this->agent('/v1/files/mkdir', ['path' => $this->join($this->path, $name)]);
            $this->newName = '';
            $this->flash = 'Folder created.';
            $this->loadFiles();
        });
    }

    public function makeFile(): void
    {
        $this->act(function () {
            $name = $this->cleanName($this->newName);
            $this->agent('/v1/files/write', ['path' => $this->join($this->path, $name), 'content' => '', 'overwrite' => false]);
            $this->newName = '';
            $this->flash = 'File created.';
            $this->loadFiles();
        });
    }

    public function deleteEntry(string $name, bool $permanent = false): void
    {
        $this->act(function () use ($name, $permanent) {
            $this->agent('/v1/files/delete', ['path' => $this->join($this->path, $this->cleanName($name)), 'permanent' => $permanent]);
            $this->flash = $permanent ? 'Deleted ' . $name . ' permanently.' : $name . ' moved to the trash (kept for 30 days).';
            $this->selected = [];
            $this->loadFiles();
        });
    }

    public function deleteSelected(): void
    {
        $this->act(function () {
            $names = $this->pickedNames();
            foreach ($names as $name) {
                $this->agent('/v1/files/delete', ['path' => $this->join($this->path, $this->cleanName($name))]);
            }
            $this->flash = count($names) . ' item(s) moved to the trash (kept for 30 days).';
            $this->selected = [];
            $this->loadFiles();
        }, 'filebulk', 20);
    }

    public function zipSelected(): void
    {
        $this->act(function () {
            $names = $this->pickedNames();
            $zip = $this->cleanName($this->zipName);
            if (!str_ends_with(strtolower($zip), '.zip')) {
                $zip .= '.zip';
            }
            $result = $this->agent('/v1/files/zip', [
                'items' => array_map(fn ($n) => $this->join($this->path, $n), $names),
                'zip' => $this->join($this->path, $zip),
            ], 600);
            $this->flash = 'Created ' . $zip . ' with ' . ($result['files'] ?? 0) . ' file(s).';
            $this->selected = [];
            $this->loadFiles();
        }, 'filebulk', 20);
    }

    public function unzipEntry(string $name): void
    {
        $this->act(function () use ($name) {
            $result = $this->agent('/v1/files/unzip', [
                'path' => $this->join($this->path, $this->cleanName($name)),
                'dest' => $this->path,
            ], 600);
            $this->flash = 'Extracted ' . ($result['extracted'] ?? 0) . ' file(s)' . (($result['skipped'] ?? 0) > 0 ? ', skipped ' . $result['skipped'] . ' (already existing or links)' : '') . '.';
            $this->loadFiles();
        }, 'filebulk', 20);
    }

    private function transferSelected(string $path, string $verb): void
    {
        $names = $this->pickedNames();
        $dest = trim($this->destPath, " \t\n\r\0/");
        $this->agent($path, [
            'items' => array_map(fn ($n) => $this->join($this->path, $n), $names),
            'dest' => $dest,
        ], 600);
        $this->flash = count($names) . ' item(s) ' . $verb . ' to /' . $dest . '.';
        $this->selected = [];
        $this->loadFiles();
    }

    public function copySelected(): void
    {
        $this->act(fn () => $this->transferSelected('/v1/files/copy', 'copied'), 'filebulk', 20);
    }

    public function moveSelected(): void
    {
        $this->act(fn () => $this->transferSelected('/v1/files/move', 'moved'), 'filebulk', 20);
    }

    public function calcSize(string $name): void
    {
        $this->act(function () use ($name) {
            $r = $this->agent('/v1/files/size', ['path' => $this->join($this->path, $this->cleanName($name))], 60);
            $mb = number_format(((float) ($r['bytes'] ?? 0)) / 1048576, 2);
            $this->flash = $name . ': ' . $mb . ' MB in ' . ($r['files'] ?? 0) . ' file(s) and ' . ($r['dirs'] ?? 0) . ' folder(s)' . (!empty($r['partial']) ? ' (very large — partial count)' : '') . '.';
        }, 'filesize', 30);
    }

    public function searchFiles(): void
    {
        $this->act(function () {
            $r = $this->agent('/v1/files/search', [
                'path' => $this->path,
                'q' => trim($this->searchQ),
                'content' => trim($this->searchContent),
                'type' => $this->searchType,
            ], 60);
            $this->searchResults = $r['results'] ?? [];
            if (!empty($r['truncated'])) {
                $this->flash = 'Showing the first matches only — narrow the search to see more.';
            }
        }, 'filesearch', 20);
    }

    public function clearSearch(): void
    {
        $this->searchResults = null;
    }

    public function openFound(string $path, string $type): void
    {
        $this->searchResults = null;
        $this->editPath = null;
        $this->act(fn () => $this->loadFiles($type === 'dir' ? $path : (str_contains($path, '/') ? Str::beforeLast($path, '/') : '')));
    }

    public function toggleTrash(): void
    {
        $this->showTrash = !$this->showTrash;
        if ($this->showTrash) {
            $this->act(fn () => $this->trashItems = $this->agent('/v1/trash/list')['items'] ?? []);
        }
    }

    public function restoreTrash(string $id): void
    {
        $this->act(function () use ($id) {
            $r = $this->agent('/v1/trash/restore', ['id' => $id]);
            $this->flash = 'Restored to /' . ($r['path'] ?? '') . '.';
            $this->trashItems = $this->agent('/v1/trash/list')['items'] ?? [];
            $this->loadFiles();
        }, 'trash', 30);
    }

    public function purgeTrash(string $id = 'all'): void
    {
        $this->act(function () use ($id) {
            $this->agent('/v1/trash/delete', $id === 'all' ? ['ids' => 'all'] : ['ids' => [$id]], 300);
            $this->flash = 'Deleted permanently.';
            $this->trashItems = $this->agent('/v1/trash/list')['items'] ?? [];
        }, 'trash', 30);
    }

    public function renameEntry(string $old, string $new): void
    {
        $this->act(function () use ($old, $new) {
            $this->agent('/v1/files/rename', [
                'from' => $this->join($this->path, $this->cleanName($old)),
                'to' => $this->join($this->path, $this->cleanName($new)),
            ]);
            $this->flash = 'Renamed.';
            $this->loadFiles();
        });
    }

    public function uploadFiles(): void
    {
        $this->act(function () {
            $maxMb = (int) (HostPanel::limits($this->service())['upload_mb'] ?? 10);
            $this->validate(['uploads' => 'required|array|max:20', 'uploads.*' => 'file|max:' . ($maxMb * 1024)], [
                'uploads.required' => 'Choose one or more files first.',
                'uploads.max' => 'Upload at most 20 files at a time.',
                'uploads.*.max' => 'Files up to ' . $maxMb . ' MB can be uploaded here.',
            ]);

            $done = [];
            foreach ($this->uploads as $file) {
                $name = $this->cleanName($file->getClientOriginalName());
                $this->agent('/v1/files/write', [
                    'path' => $this->join($this->path, $name),
                    'content' => base64_encode($file->get()),
                ], 300);
                $done[] = $name;
            }
            $this->uploads = [];
            $this->flash = 'Uploaded ' . count($done) . ' file(s): ' . implode(', ', array_slice($done, 0, 5)) . (count($done) > 5 ? '…' : '') . '.';
            $this->loadFiles();
        }, 'upload', 30);
    }

    // ------------------------------------------------------------- databases
    private function loadDatabases(): void
    {
        $dbData = $this->agent('/v1/db/list');
        $this->databases = $dbData['databases'] ?? [];
        $this->dbLimitMb = (int) ($dbData['limit_mb'] ?? 0);
        $this->dbUsers = [];
        $this->dbUserMeta = [];
        $this->caps = $this->caps ?: $this->capabilities();
        if ((int) ($this->caps['api'] ?? 1) >= 2) {
            $data = $this->agent('/v1/dbusers/list');
            $this->dbUsers = $data['users'] ?? [];
            $this->dbUserMeta = ['limit' => (int) ($data['limit'] ?? 0), 'remote' => (bool) ($data['remote_allowed'] ?? false)];
        }
        if ($this->grantDb === '' && $this->databases !== []) {
            $this->grantDb = $this->databases[0]['name'];
        }
        if ($this->importDb === '' && $this->databases !== []) {
            $this->importDb = $this->databases[0]['name'];
        }
    }

    public function createDbUser(): void
    {
        $this->act(function () {
            $password = $this->dbuPassword !== '' ? $this->dbuPassword : Str::random(20);
            $r = $this->agent('/v1/dbusers/create', [
                'label' => strtolower(trim($this->dbuLabel)),
                'password' => $password,
                'host' => trim($this->dbuHost) ?: 'localhost',
            ], 60);
            $this->secretLabel = 'Database user ' . ($r['name'] ?? '') . ' — allowed from ' . ($r['host'] ?? 'localhost') . ' — password (shown once):';
            $this->secret = $password;
            $this->dbuLabel = $this->dbuPassword = '';
            $this->loadDatabases();
            $this->flash = 'Database user created. Now give it access to a database below.';
        }, 'db', 20);
    }

    public function deleteDbUser(string $name): void
    {
        $this->act(function () use ($name) {
            $this->agent('/v1/dbusers/delete', ['name' => $name], 60);
            $this->loadDatabases();
            $this->flash = 'Database user deleted.';
        }, 'db', 20);
    }

    public function changeDbUserPassword(string $name, string $password): void
    {
        $this->act(function () use ($name, $password) {
            $this->agent('/v1/dbusers/password', ['name' => $name, 'password' => $password]);
            $this->flash = 'Password changed for ' . $name . '.';
        }, 'db', 20);
    }

    public function grantAccess(): void
    {
        $this->act(function () {
            $this->agent('/v1/dbusers/grant', [
                'name' => $this->grantUser,
                'db' => $this->grantDb,
                'preset' => $this->grantPreset,
            ], 60);
            $this->loadDatabases();
            $this->flash = 'Permissions saved.';
        }, 'db', 20);
    }

    public function revokeAccess(string $name, string $db): void
    {
        $this->act(function () use ($name, $db) {
            $this->agent('/v1/dbusers/revoke', ['name' => $name, 'db' => $db], 60);
            $this->loadDatabases();
            $this->flash = 'Access removed.';
        }, 'db', 20);
    }

    public function importSql(): void
    {
        $this->act(function () {
            $this->agent('/v1/db/import', ['name' => $this->importDb, 'path' => trim($this->importPath, " /\t\n")], 4000);
            $this->flash = 'Import finished.';
        }, 'dbimport', 4);
    }

    public function createDatabase(): void
    {
        $this->act(function () {
            $name = strtolower(trim($this->dbName));
            $password = $this->dbPassword !== '' ? $this->dbPassword : Str::random(20);
            $result = $this->agent('/v1/db/create', ['name' => $name, 'password' => $password]);

            $this->secretLabel = 'Database ' . ($result['name'] ?? $name) . ' — host localhost, user ' . ($result['user'] ?? $name) . ' — password (shown once):';
            $this->secret = $password;
            $this->dbName = $this->dbPassword = '';
            $this->loadDatabases();
            $this->flash = 'Database created.';
        }, 'db', 20);
    }

    public function deleteDatabase(string $name): void
    {
        $this->act(function () use ($name) {
            $this->agent('/v1/db/delete', ['name' => $name], 60);
            $this->loadDatabases();
            $this->flash = 'Database deleted.';
        }, 'db', 20);
    }

    public function changeDatabasePassword(string $name, string $password): void
    {
        $this->act(function () use ($name, $password) {
            $this->agent('/v1/db/password', ['name' => $name, 'password' => $password]);
            $this->flash = 'Password changed for ' . $name . '.';
        }, 'db', 20);
    }

    // --------------------------------------------------------------- domains
    public function addDomain(): void
    {
        $this->act(function () {
            $this->agent('/v1/domains/add', [
                'domain' => strtolower(trim($this->domainName)),
                'docroot' => trim($this->domainRoot),
            ], 60);
            $this->domainName = $this->domainRoot = '';
            $this->loadDomains();
            $this->flash = 'Domain added. Point its A record to the server IP shown below.';
        }, 'domain', 20);
    }

    public function removeDomain(string $domain): void
    {
        $this->act(function () use ($domain) {
            $this->agent('/v1/domains/remove', ['domain' => $domain], 60);
            $this->manageDomain = null;
            $this->loadDomains();
            $this->flash = $domain . ' removed (with its subdomains and aliases). Your files were kept.';
        }, 'domain', 20);
    }

    public function issueSsl(string $domain): void
    {
        $this->act(function () use ($domain) {
            $this->agent('/v1/ssl/issue', ['domain' => $domain], 240);
            $this->tab === 'ssl' ? $this->loadSsl() : $this->loadDomains();
            $this->flash = 'SSL certificate installed for ' . $domain . '. It renews automatically.';
        }, 'ssl', 6);
    }

    private function loadDomains(): void
    {
        $this->domains = $this->agent('/v1/domains/list')['domains'] ?? [];
        $mains = collect($this->domains)->filter(fn ($d) => empty($d['sub']) && empty($d['alias_of']))->pluck('domain');
        if (!$mains->contains($this->subParent)) {
            $this->subParent = (string) ($mains->first() ?? '');
        }
        if (!$mains->contains($this->aliasTarget)) {
            $this->aliasTarget = (string) ($mains->first() ?? '');
        }
        $this->caps = $this->caps ?: $this->capabilities();
    }

    public function addAlias(): void
    {
        $this->act(function () {
            $this->agent('/v1/aliases/add', ['target' => strtolower(trim($this->aliasTarget)), 'alias' => strtolower(trim($this->aliasName))], 60);
            $this->flash = 'Alias ' . strtolower(trim($this->aliasName)) . ' added. Point its A record to the server IP.';
            $this->aliasName = '';
            $this->loadDomains();
        }, 'domain', 20);
    }

    public function showVerification(): void
    {
        $this->act(function () {
            $this->verifyInfo = $this->agent('/v1/domains/verify_info', ['domain' => strtolower(trim($this->domainName))]);
        }, 'domaincheck', 20);
    }

    public function checkDomain(string $domain): void
    {
        $entry = collect($this->domains)->firstWhere('domain', $domain);
        if (!$entry) {
            return;
        }
        $this->act(function () use ($domain) {
            $this->domainCheck = $this->agent('/v1/domains/check', ['domain' => $domain], 60);
        }, 'domaincheck', 20);
    }

    public function saveDocroot(): void
    {
        $this->act(function () {
            if ($this->manageDomain === null) {
                return;
            }
            $this->agent('/v1/domains/docroot', ['domain' => $this->manageDomain, 'docroot' => trim($this->newDocroot)], 90);
            $this->flash = 'Website folder changed.';
            $this->loadDomains();
        }, 'domain', 20);
    }

    public function saveSecurity(): void
    {
        $this->act(function () {
            if ($this->manageDomain === null) {
                return;
            }
            $this->agent('/v1/domains/security', [
                'domain' => $this->manageDomain,
                'autoindex' => $this->secAutoindex,
                'hotlink' => $this->secHotlink,
                'hotlink_allowed' => $this->lines($this->secHotlinkAllowed),
                'ip_allow' => $this->lines($this->secIpAllow),
                'ip_deny' => $this->lines($this->secIpDeny),
            ], 90);
            $this->flash = 'Security settings saved for ' . $this->manageDomain . '.';
            $this->loadDomains();
        }, 'domain', 20);
    }

    public function addSubdomain(): void
    {
        $this->act(function () {
            $result = $this->agent('/v1/subdomains/add', [
                'label' => strtolower(trim($this->subLabel)),
                'parent' => strtolower(trim($this->subParent)),
                'docroot' => trim($this->subRoot),
            ], 60);
            $this->subLabel = $this->subRoot = '';
            $this->loadDomains();
            $this->flash = 'Subdomain ' . ($result['domain'] ?? '') . ' added. Point its A record to the server IP shown above.';
        }, 'domain', 20);
    }

    public function openManage(string $domain): void
    {
        // Only domains that the agent listed for THIS account can be opened.
        $entry = collect($this->domains)->firstWhere('domain', $domain);
        if (!$entry) {
            return;
        }

        $this->flash = $this->error = null;
        $this->manageDomain = $domain;
        $redirect = is_array($entry['redirect'] ?? null) ? $entry['redirect'] : [];
        $this->redirectUrl = (string) ($redirect['url'] ?? '');
        $this->redirectCode = (string) ($redirect['code'] ?? '301');
        $this->redirectKeep = (bool) ($redirect['keep_path'] ?? true);
        $pages = is_array($entry['error_pages'] ?? null) ? $entry['error_pages'] : [];
        $this->err403 = (string) ($pages['403'] ?? '');
        $this->err404 = (string) ($pages['404'] ?? '');
        $this->err500 = (string) ($pages['500'] ?? '');
        $this->newDocroot = (string) ($entry['docroot'] ?? '');
        $sec = is_array($entry['security'] ?? null) ? $entry['security'] : [];
        $this->secAutoindex = !empty($sec['autoindex']);
        $this->secHotlink = !empty($sec['hotlink']['enabled']);
        $this->secHotlinkAllowed = implode("\n", $sec['hotlink']['allowed'] ?? []);
        $this->secIpAllow = implode("\n", $sec['ip_allow'] ?? []);
        $this->secIpDeny = implode("\n", $sec['ip_deny'] ?? []);
        $web = is_array($entry['web'] ?? null) ? $entry['web'] : [];
        $this->webRedirects = array_map(fn ($r) => ['from' => (string) $r['from'], 'to' => (string) $r['to'], 'code' => (string) $r['code']], $web['redirects'] ?? []);
        while (count($this->webRedirects) < 3) {
            $this->webRedirects[] = ['from' => '', 'to' => '', 'code' => '301'];
        }
        $this->webMime = collect($web['mime'] ?? [])->map(fn ($t, $e) => ['ext' => (string) $e, 'type' => (string) $t])->values()->all();
        while (count($this->webMime) < 2) {
            $this->webMime[] = ['ext' => '', 'type' => ''];
        }
        $hd = is_array($web['headers'] ?? null) ? $web['headers'] : [];
        $this->hdFrame = !empty($hd['x_frame_options']);
        $this->hdNosniff = !empty($hd['x_content_type_options']);
        $this->hdReferrer = !empty($hd['referrer_policy']);
        $this->hdHsts = !empty($hd['hsts']);
        $this->webCacheDays = (string) ($web['cache_days'] ?? 0);
        $m = is_array($web['maintenance'] ?? null) ? $web['maintenance'] : [];
        $this->maintOn = !empty($m['enabled']);
        $this->maintMsg = (string) ($m['message'] ?? '');
        $this->maintAllow = implode("\n", $m['allow'] ?? []);
        $this->wildcardOn = !empty($entry['wildcard']);
        $php = is_array($entry['php'] ?? null) ? $entry['php'] : [];
        $this->dphpMem = (string) ($php['memory_limit'] ?? '');
        $this->dphpUpload = (string) ($php['upload_max_filesize'] ?? '');
        $this->dphpPost = (string) ($php['post_max_size'] ?? '');
        $this->dphpExec = (string) ($php['max_execution_time'] ?? '');
        $this->dphpVars = (string) ($php['max_input_vars'] ?? '');
    }

    public function closeManage(): void
    {
        $this->manageDomain = null;
    }

    public function saveRedirect(): void
    {
        $this->act(function () {
            if ($this->manageDomain === null) {
                return;
            }
            $url = trim($this->redirectUrl);
            $this->agent('/v1/domains/redirect', [
                'domain' => $this->manageDomain,
                'url' => $url,
                'code' => (int) $this->redirectCode,
                'keep_path' => $this->redirectKeep,
            ], 60);
            $this->flash = $url === '' ? 'Redirect removed.' : 'Redirect saved. Visitors of ' . $this->manageDomain . ' are now sent to ' . $url . '.';
            $this->loadDomains();
        }, 'domain', 20);
    }

    public function saveErrorPages(): void
    {
        $this->act(function () {
            if ($this->manageDomain === null) {
                return;
            }
            $this->agent('/v1/domains/errorpages', [
                'domain' => $this->manageDomain,
                'pages' => ['403' => trim($this->err403), '404' => trim($this->err404), '500' => trim($this->err500)],
                'create' => $this->errCreate,
            ], 60);
            $this->flash = 'Error pages saved.';
            $this->loadDomains();
        }, 'domain', 20);
    }

    // ------------------------------------------------------------------- php
    private function loadPhp(): void
    {
        $data = $this->agent('/v1/php/get');
        $this->phpInfo = $data;
        $s = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        $this->phpVersion = (string) ($data['version'] ?? '');
        $this->phpMemory = (string) ($s['memory_limit'] ?? '');
        $this->phpUpload = (string) ($s['upload_max_filesize'] ?? '');
        $this->phpPost = (string) ($s['post_max_size'] ?? '');
        $this->phpExec = (string) ($s['max_execution_time'] ?? '');
        $this->phpVars = (string) ($s['max_input_vars'] ?? '');
        $this->envText = '';
        $this->caps = $this->caps ?: $this->capabilities();
        if ((int) ($this->caps['api'] ?? 1) >= 2) {
            $vars = $this->agent('/v1/env/list')['vars'] ?? [];
            $this->envText = collect($vars)->map(fn ($v, $k) => $k . '=' . $v)->implode("\n");
        }
    }

    public function saveEnv(): void
    {
        $this->act(function () {
            $vars = [];
            foreach (preg_split('/\R/', $this->envText) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (!str_contains($line, '=')) {
                    throw new AgentException('Write each variable as NAME=value, one per line.');
                }
                [$k, $v] = explode('=', $line, 2);
                $vars[trim($k)] = trim($v);
            }
            $this->agent('/v1/env/set', ['vars' => (object) $vars], 90);
            $this->flash = 'Environment variables saved (available to PHP via getenv() / $_ENV).';
            $this->loadPhp();
        }, 'php', 10);
    }

    public function savePhp(): void
    {
        $this->act(function () {
            $this->agent('/v1/php/set', [
                'version' => trim($this->phpVersion),
                'settings' => [
                    'memory_limit' => strtoupper(trim($this->phpMemory)),
                    'upload_max_filesize' => strtoupper(trim($this->phpUpload)),
                    'post_max_size' => strtoupper(trim($this->phpPost)),
                    'max_execution_time' => trim($this->phpExec),
                    'max_input_vars' => trim($this->phpVars),
                ],
            ], 90);
            $this->loadPhp();
            $this->flash = 'PHP settings saved for all your websites.';
        }, 'php', 10);
    }

    // ------------------------------------------------------------------ cron
    private function loadCron(): void
    {
        $data = $this->agent('/v1/cron/list');
        $this->cronJobs = $data['jobs'] ?? [];
        $this->cronMeta = [
            'limit' => (int) ($data['limit'] ?? 0),
            'min_interval' => (int) ($data['min_interval'] ?? 5),
            'domains' => $data['domains'] ?? [],
        ];
    }

    public function addCron(): void
    {
        $this->act(function () {
            $schedule = $this->cronPreset === 'custom' ? trim($this->cronCustom) : (self::CRON_PRESETS[$this->cronPreset] ?? '');
            if ($schedule === '') {
                throw new AgentException('Choose how often the job should run.');
            }
            $this->agent('/v1/cron/add', [
                'schedule' => $schedule,
                'type' => $this->cronType,
                'target' => trim($this->cronTarget),
                'args' => trim($this->cronArgs),
            ], 60);
            $this->cronTarget = $this->cronArgs = '';
            $this->loadCron();
            $this->flash = 'Cron job added.';
        }, 'cron', 20);
    }

    public function deleteCron(string $id): void
    {
        $this->act(function () use ($id) {
            $this->agent('/v1/cron/delete', ['id' => $id], 60);
            $this->loadCron();
            $this->flash = 'Cron job deleted.';
        }, 'cron', 20);
    }

    public function toggleCron(string $id, bool $enabled): void
    {
        $this->act(function () use ($id, $enabled) {
            $this->agent('/v1/cron/toggle', ['id' => $id, 'enabled' => $enabled], 60);
            $this->loadCron();
            $this->flash = $enabled ? 'Cron job resumed.' : 'Cron job paused.';
        }, 'cron', 20);
    }

    // ----------------------------------------------------------------- email
    private function loadEmail(): void
    {
        $this->caps = $this->capabilities();
        $this->domains = $this->agent('/v1/domains/list')['domains'] ?? [];
        $this->mailboxes = [];
        $this->mailUsage = [];
        $this->forwards = [];
        $this->mailLogLines = [];
        $this->dkimInfo = [];
        $this->rulesFor = null;
        if ($this->caps['mail_enabled'] ?? false) {
            $mail = $this->agent('/v1/mail/list', [], 60);
            $this->mailboxes = $mail['mailboxes'] ?? [];
            $this->mailUsage = $mail['usage'] ?? [];
            if ((int) ($this->caps['api'] ?? 1) >= 2) {
                $this->forwards = $this->agent('/v1/mail/forwards');
            }
            if ((int) ($this->caps['api'] ?? 1) >= 5) {
                $this->dkimInfo = $this->agent('/v1/dkim/status', [], 60);
            }
            $this->mailRate = [];
            $this->mailQueue = [];
            if ((int) ($this->caps['api'] ?? 1) >= 8) {
                $this->mailRate = $this->agent('/v1/mail/rate');
            }
        }
        $first = $this->domains[0]['domain'] ?? '';
        foreach (['mailDomain', 'fwdDomain', 'catchDomain'] as $prop) {
            if ($this->{$prop} === '' || !collect($this->domains)->contains('domain', $this->{$prop})) {
                $this->{$prop} = $first;
            }
        }
    }

    private function reloadMail(): void
    {
        $mail = $this->agent('/v1/mail/list', [], 60);
        $this->mailboxes = $mail['mailboxes'] ?? [];
        $this->mailUsage = $mail['usage'] ?? [];
        $this->forwards = $this->agent('/v1/mail/forwards');
    }

    public function createMailbox(): void
    {
        $this->act(function () {
            $this->agent('/v1/mail/create', [
                'local' => strtolower(trim($this->mailLocal)),
                'domain' => strtolower(trim($this->mailDomain)),
                'password' => $this->mailPassword,
            ], 60);
            $this->flash = 'Mailbox ' . strtolower(trim($this->mailLocal)) . '@' . strtolower(trim($this->mailDomain)) . ' created.';
            $this->mailLocal = $this->mailPassword = '';
            $this->reloadMail();
        }, 'mail', 20);
    }

    public function deleteMailbox(string $address): void
    {
        $this->act(function () use ($address) {
            $this->agent('/v1/mail/delete', ['address' => $address], 60);
            $this->reloadMail();
            $this->flash = $address . ' deleted.';
        }, 'mail', 20);
    }

    public function changeMailPassword(string $address, string $password): void
    {
        $this->act(function () use ($address, $password) {
            $this->agent('/v1/mail/password', ['address' => $address, 'password' => $password], 60);
            $this->flash = 'Password changed for ' . $address . '.';
        }, 'mail', 20);
    }

    public function addForwarder(): void
    {
        $this->act(function () {
            $r = $this->agent('/v1/mail/forward_set', [
                'local' => strtolower(trim($this->fwdLocal)),
                'domain' => strtolower(trim($this->fwdDomain)),
                'to' => array_map('strtolower', $this->lines($this->fwdTo)),
            ], 60);
            $this->flash = 'Forwarder ' . ($r['address'] ?? '') . ' saved.';
            $this->fwdLocal = $this->fwdTo = '';
            $this->reloadMail();
        }, 'mail', 20);
    }

    public function deleteForwarder(string $address): void
    {
        $this->act(function () use ($address) {
            $this->agent('/v1/mail/forward_delete', ['address' => $address], 60);
            $this->reloadMail();
            $this->flash = 'Forwarder deleted.';
        }, 'mail', 20);
    }

    public function saveCatchAll(string $to = ''): void
    {
        $this->act(function () use ($to) {
            $this->agent('/v1/mail/catchall', ['domain' => strtolower(trim($this->catchDomain)), 'to' => strtolower(trim($to !== '' ? $to : $this->catchTo))], 60);
            $this->flash = 'Catch-all saved.';
            $this->reloadMail();
        }, 'mail', 20);
    }

    public function clearCatchAll(string $domain): void
    {
        $this->act(function () use ($domain) {
            $this->agent('/v1/mail/catchall', ['domain' => $domain, 'to' => ''], 60);
            $this->flash = 'Catch-all turned off for ' . $domain . '.';
            $this->reloadMail();
        }, 'mail', 20);
    }

    public function enableDkim(string $domain): void
    {
        $this->act(function () use ($domain) {
            $r = $this->agent('/v1/dkim/enable', ['domain' => $domain], 180);
            $this->flash = !empty($r['added_to_dns'])
                ? 'DKIM signing is on for ' . $domain . ' and the record was added to your DNS zone.'
                : 'DKIM signing is on for ' . $domain . '. Add the TXT record shown below at your DNS provider.';
            $this->dkimInfo = $this->agent('/v1/dkim/status', [], 60);
        }, 'dkim', 10);
    }

    public function disableDkim(string $domain): void
    {
        $this->act(function () use ($domain) {
            $this->agent('/v1/dkim/disable', ['domain' => $domain], 180);
            $this->flash = 'DKIM signing is off for ' . $domain . '.';
            $this->dkimInfo = $this->agent('/v1/dkim/status', [], 60);
        }, 'dkim', 10);
    }

    public function editRules(string $address): void
    {
        $this->act(function () use ($address) {
            if (!in_array($address, $this->mailboxes, true)) {
                throw new AgentException('Mailbox not found.');
            }
            $r = $this->agent('/v1/mail/rules_get', ['address' => $address]);
            if (empty($r['ready'])) {
                throw new AgentException('Mailbox rules are not set up on this server yet.');
            }
            $rows = array_map(fn ($f) => ['field' => $f['field'], 'op' => $f['op'], 'value' => $f['value'], 'action' => $f['action'], 'folder' => $f['folder'] ?? ''], $r['filters'] ?? []);
            while (count($rows) < 5) {
                $rows[] = ['field' => 'from', 'op' => 'contains', 'value' => '', 'action' => 'folder', 'folder' => ''];
            }
            $this->ruleRows = array_slice($rows, 0, 20);
            $ar = $r['autoresponder'] ?? null;
            $this->arOn = (bool) $ar;
            $this->arSubject = (string) ($ar['subject'] ?? '');
            $this->arBody = (string) ($ar['body'] ?? '');
            $this->arDays = (string) ($ar['days'] ?? 1);
            $this->arStart = (string) ($ar['start'] ?? '');
            $this->arEnd = (string) ($ar['end'] ?? '');
            $this->rulesFor = $address;
        });
    }

    public function addRuleRow(): void
    {
        if (count($this->ruleRows) < 20) {
            $this->ruleRows[] = ['field' => 'from', 'op' => 'contains', 'value' => '', 'action' => 'folder', 'folder' => ''];
        }
    }

    public function saveRules(): void
    {
        $this->act(function () {
            if ($this->rulesFor === null) {
                return;
            }
            $filters = [];
            foreach ($this->ruleRows as $row) {
                if (trim((string) ($row['value'] ?? '')) === '') {
                    continue;
                }
                $filters[] = [
                    'field' => (string) ($row['field'] ?? ''),
                    'op' => (string) ($row['op'] ?? 'contains'),
                    'value' => trim((string) $row['value']),
                    'action' => (string) ($row['action'] ?? ''),
                    'folder' => trim((string) ($row['folder'] ?? '')),
                ];
            }
            $this->agent('/v1/mail/rules_set', [
                'address' => $this->rulesFor,
                'filters' => $filters,
                'autoresponder' => ['enabled' => $this->arOn, 'subject' => trim($this->arSubject), 'body' => trim($this->arBody),
                    'days' => (int) $this->arDays, 'start' => trim($this->arStart), 'end' => trim($this->arEnd)],
            ], 90);
            $this->flash = 'Rules saved for ' . $this->rulesFor . '.';
            $this->rulesFor = null;
        }, 'rules', 20);
    }

    public function cancelRules(): void
    {
        $this->rulesFor = null;
    }

    public function openPhpMyAdmin()
    {
        $url = null;
        $this->act(function () use (&$url) {
            $service = Service::with('product.server')->find($this->serviceId);
            $settings = \App\Helpers\ExtensionHelper::settingsToArray($service->product->server->settings);
            $base = rtrim(trim((string) ($settings['pma_url'] ?? '')), '/');
            if ($base === '') {
                throw new AgentException('phpMyAdmin is not set up on this server.');
            }
            $r = $this->agent('/v1/pma/ticket');
            $url = $base . '/hostpanel-signon.php?ticket=' . urlencode((string) ($r['ticket'] ?? ''));
        }, 'pma', 8);

        if ($url !== null) {
            return $this->redirect($url);
        }
    }

    public function loadMailLog(): void
    {
        $this->act(function () {
            $this->mailLogLines = $this->agent('/v1/mail/log', ['lines' => 150], 60)['lines'] ?? [];
            if ($this->mailLogLines === []) {
                $this->flash = 'No recent mail log lines found for your domains.';
            }
        }, 'maillog', 10);
    }

    // --------------------------------------------------------------- backups
    private function loadBackups(): void
    {
        $data = $this->agent('/v1/backups/list');
        $this->backups = $data['backups'] ?? [];
        $this->backupInfo = $data;
        $this->backupRunning = (bool) ($data['running'] ?? false);
        if (!empty($data['error'])) {
            $this->error = (string) $data['error'];
        }
        $this->remoteBackups = [];
        if (!empty($data['remote']['enabled'])) {
            $this->remoteBackups = $this->agent('/v1/backups/remote_list')['items'] ?? [];
        }
        $sch = is_array($data['schedule'] ?? null) ? $data['schedule'] : [];
        $this->schFreq = (string) ($sch['freq'] ?? 'off');
        $this->schHour = (string) ($sch['hour'] ?? 3);
        $this->schWeekday = (string) ($sch['weekday'] ?? 0);
        $this->schKeep = (string) ($sch['keep'] ?? 3);
        $this->schMail = (bool) ($sch['include_mail'] ?? true);
    }

    public function saveSchedule(): void
    {
        $this->act(function () {
            $this->agent('/v1/backups/schedule', [
                'freq' => $this->schFreq,
                'hour' => (int) $this->schHour,
                'weekday' => (int) $this->schWeekday,
                'keep' => (int) $this->schKeep,
                'include_mail' => $this->schMail,
            ], 60);
            $this->flash = $this->schFreq === 'off' ? 'Automatic backups turned off.' : 'Automatic backups scheduled.';
            $this->loadBackups();
        }, 'backup', 20);
    }

    public function verifyBackup(string $name): void
    {
        $this->act(function () use ($name) {
            $r = $this->agent('/v1/backups/verify', ['name' => $name], 3600);
            if (!empty($r['ok'])) {
                $this->flash = 'Backup verified: ' . ($r['files'] ?? 0) . ' file(s), ' . ($r['databases'] ?? 0) . ' database(s)' . (($r['mailboxes'] ?? 0) > 0 ? ', ' . $r['mailboxes'] . ' mailbox(es)' : '') . ' — readable and intact.';
            } else {
                $this->error = 'This backup is damaged: ' . ($r['problem'] ?? 'verification failed') . ' Create a new backup.';
            }
            $this->loadBackups();
        }, 'backupverify', 6);
    }

    public function openBackup(string $name, string $path = ''): void
    {
        $this->act(function () use ($name, $path) {
            if (!collect($this->backups)->contains('name', $name)) {
                throw new AgentException('Backup not found.');
            }
            $r = $this->agent('/v1/backups/browse', ['name' => $name, 'path' => trim($path, '/')], 400);
            $this->browseBackup = $name;
            $this->browsePath = (string) ($r['path'] ?? '');
            $this->browseEntries = $r['entries'] ?? [];
            $this->browseSelected = [];
            if (!empty($r['partial'])) {
                $this->flash = 'This backup is large — only part of the list is shown.';
            }
        }, 'backupbrowse', 10);
    }

    public function browseInto(string $child): void
    {
        if ($this->browseBackup !== null) {
            $this->openBackup($this->browseBackup, $this->join($this->browsePath, $this->cleanName($child)));
        }
    }

    public function browseUp(): void
    {
        if ($this->browseBackup !== null) {
            $this->openBackup($this->browseBackup, str_contains($this->browsePath, '/') ? Str::beforeLast($this->browsePath, '/') : '');
        }
    }

    public function closeBrowse(): void
    {
        $this->browseBackup = null;
        $this->browseEntries = [];
    }

    public function restoreSelected(): void
    {
        $this->act(function () {
            if ($this->browseBackup === null) {
                return;
            }
            $known = array_column($this->browseEntries, 'name');
            $picked = array_values(array_filter($this->browseSelected, fn ($n) => is_string($n) && in_array($n, $known, true)));
            if ($picked === []) {
                throw new AgentException('Tick the files or folders to restore.');
            }
            $this->agent('/v1/backups/restore_paths', [
                'name' => $this->browseBackup,
                'paths' => array_map(fn ($n) => $this->join($this->browsePath, $n), $picked),
                'overwrite' => $this->restoreOverwrite,
            ], 1800);
            $this->flash = count($picked) . ' item(s) restored from the backup' . ($this->restoreOverwrite ? ' (existing files were overwritten)' : ' (existing files were kept)') . '.';
            $this->browseSelected = [];
        }, 'restore', 6);
    }

    public function restoreMailbox(string $name, string $address): void
    {
        $this->act(function () use ($name, $address) {
            $this->agent('/v1/backups/restore_mail', ['name' => $name, 'address' => $address], 1800);
            $this->flash = 'Mail of ' . $address . ' restored from the backup (newer messages were kept).';
        }, 'restore', 6);
    }

    /** wire:poll target while a backup is running. */
    public function scanMalware(): void
    {
        $this->act(function () {
            $this->agent('/v1/malware/scan', [], 60);
            $this->flash = 'Scan started. This can take several minutes for large sites; this page updates itself.';
            $this->malwareInfo = $this->agent('/v1/malware/status');
        }, 'scan', 6);
    }

    public function pollMalware(): void
    {
        $this->act(function () {
            $this->malwareInfo = $this->agent('/v1/malware/status');
            if (empty($this->malwareInfo['running'])) {
                $n = count($this->malwareInfo['found'] ?? []);
                $this->flash = $n > 0 ? 'Scan finished: ' . $n . ' suspicious file(s) found.' : 'Scan finished: nothing suspicious found.';
            }
        }, 'poll', 120);
    }

    public function malwareAction(string $id, string $action): void
    {
        $this->act(function () use ($id, $action) {
            if (!collect($this->malwareInfo['found'] ?? [])->contains('id', $id)) {
                throw new AgentException('That finding is no longer in the list.');
            }
            $this->agent('/v1/malware/action', ['id' => $id, 'action' => $action], 60);
            $this->flash = ['quarantine' => 'File moved to quarantine (folder .quarantine, unreadable).', 'delete' => 'File deleted.', 'ignore' => 'Marked as safe.'][$action] ?? 'Done.';
            $this->malwareInfo = $this->agent('/v1/malware/status');
        }, 'scanact', 30);
    }

    public function runSiteReport(): void
    {
        $this->act(function () {
            $this->siteReport = $this->agent('/v1/site/report', [], 180);
        }, 'sitereport', 6);
    }

    public function loadMailQueue(): void
    {
        $this->act(function () {
            $this->mailQueue = $this->agent('/v1/mail/queue', [], 60);
        }, 'queue', 12);
    }

    public function queueAction(string $id, string $action): void
    {
        $this->act(function () use ($id, $action) {
            $this->agent('/v1/mail/queue_action', ['id' => $id, 'action' => $action], 60);
            $this->flash = $action === 'delete' ? 'Message removed from the queue.' : 'The server will try to deliver it again now.';
            $this->mailQueue = $this->agent('/v1/mail/queue', [], 60);
        }, 'queue', 30);
    }

    public function pollBackups(): void
    {
        $wasRunning = $this->backupRunning;
        $this->act(function () use ($wasRunning) {
            $this->loadBackups();
            if ($wasRunning && !$this->backupRunning && $this->error === null) {
                $this->flash = 'Backup finished.';
            }
        }, 'poll', 120);
    }

    public function createBackup(): void
    {
        $this->act(function () {
            $this->agent('/v1/backups/create', ['include_mail' => $this->includeMail], 30);
            $this->flash = 'Backup started. It runs in the background — this page updates when it is done.';
            $this->loadBackups();
        }, 'backup', 6);
    }

    public function deleteBackup(string $name): void
    {
        $this->act(function () use ($name) {
            $this->agent('/v1/backups/delete', ['name' => $name]);
            $this->flash = 'Backup deleted.';
            $this->loadBackups();
        }, 'backup', 20);
    }

    public function restoreBackup(string $name): void
    {
        $this->act(function () use ($name) {
            $this->agent('/v1/backups/restore', ['name' => $name], 1800);
            $this->flash = 'Backup restored: files and databases from that backup were put back.';
        }, 'restore', 3);
    }

    // ----------------------------------------------------------------- sites
    private function loadSites(): void
    {
        $this->sitesInfo = $this->agent('/v1/wp/sites', [], 120);
        $this->domains = $this->agent('/v1/domains/list')['domains'] ?? [];
        $paths = array_column($this->sitesInfo['sites'] ?? [], 'path');
        if (!in_array($this->stgSource, $paths, true)) {
            $this->stgSource = (string) ($paths[0] ?? '');
        }
        $usable = collect($this->domains)->filter(fn ($d) => empty($d['redirect']) && empty($d['app']));
        if ($this->stgDomain === '' || !$usable->contains('domain', $this->stgDomain)) {
            $this->stgDomain = (string) ($usable->first()['domain'] ?? '');
        }
    }

    public function createStaging(): void
    {
        $this->siteResult = null;
        $this->act(function () {
            if (!collect($this->sitesInfo['sites'] ?? [])->contains('path', $this->stgSource)) {
                throw new AgentException('Choose one of your WordPress sites.');
            }
            $r = $this->agent('/v1/wp/staging_create', [
                'path' => $this->stgSource,
                'domain' => $this->stgDomain,
                'sub' => strtolower(trim($this->stgSub)),
                'protect' => $this->stgProtect,
            ], 3600);
            $this->siteResult = ['url' => (string) ($r['url'] ?? ''), 'user' => (string) ($r['user'] ?? ''), 'password' => (string) ($r['password'] ?? '')];
            $this->flash = 'Staging copy created.';
            $this->loadSites();
        }, 'staging', 3);
    }

    public function deleteStaging(string $id): void
    {
        $this->act(function () use ($id) {
            if (!collect($this->sitesInfo['staging'] ?? [])->contains('id', $id)) {
                throw new AgentException('Staging copy not found.');
            }
            $this->agent('/v1/wp/staging_delete', ['id' => $id], 600);
            $this->flash = 'Staging copy deleted (files and database).';
            $this->loadSites();
        }, 'staging', 6);
    }

    public function updateSite(string $path, string $what): void
    {
        $this->appLog = null;
        $this->act(function () use ($path, $what) {
            if (!collect($this->sitesInfo['sites'] ?? [])->contains('path', $path)) {
                throw new AgentException('Choose one of your WordPress sites.');
            }
            $r = $this->agent('/v1/wp/update', ['path' => $path, 'what' => $what], 3600);
            $this->appLog = (string) ($r['log'] ?? '') ?: null;
            if (!empty($r['ok'])) {
                $this->flash = 'Update finished. A restore point was created first; use it if something looks wrong.';
            } else {
                $this->error = 'The update reported an error — see the output below. You can go back with the restore point.';
            }
            $this->loadSites();
        }, 'wpupdate', 4);
    }

    public function restorePoint(string $id): void
    {
        $this->act(function () use ($id) {
            if (!collect($this->sitesInfo['points'] ?? [])->contains('id', $id)) {
                throw new AgentException('Restore point not found.');
            }
            $this->agent('/v1/wp/restore', ['id' => $id], 3600);
            $this->flash = 'The site was put back to the state of the restore point (uploads were not touched).';
            $this->loadSites();
        }, 'wpupdate', 4);
    }

    public function deletePoint(string $id): void
    {
        $this->act(function () use ($id) {
            $this->agent('/v1/wp/point_delete', ['id' => $id], 60);
            $this->flash = 'Restore point deleted.';
            $this->loadSites();
        }, 'wpupdate', 12);
    }

    public function importSite(): void
    {
        $this->siteResult = null;
        $this->act(function () {
            $r = $this->agent('/v1/migrate/import', [
                'archive' => trim($this->migArchive, " /\t\n"),
                'dest' => trim($this->migDest, " /\t\n"),
                'sql' => trim($this->migSql, " /\t\n"),
                'database' => strtolower(trim($this->migDb)),
                'old_url' => trim($this->migOldUrl),
                'new_url' => trim($this->migNewUrl),
            ], 7200);
            $this->flash = 'Site imported into /' . ($r['path'] ?? '') . '.';
            if (!empty($r['database'])) {
                $this->secretLabel = 'Database ' . $r['database'] . ' (user ' . $r['database'] . ') — password, shown once:' . (!empty($r['wordpress']) ? ' (wp-config.php was updated for you)' : ' (enter it in your application\'s settings)');
                $this->secret = (string) ($r['db_password'] ?? '');
            }
            $this->migArchive = $this->migSql = $this->migDb = $this->migOldUrl = $this->migNewUrl = '';
        }, 'migrate', 3);
    }

    // ------------------------------------------------------------------ sftp
    private function loadSftp(): void
    {
        $this->sftpInfo = $this->agent('/v1/sftp/list');
        $this->sfKeyFor = null;
    }

    private function sftpLabelOrFail(string $label): string
    {
        if (!collect($this->sftpInfo['users'] ?? [])->contains('label', $label)) {
            throw new AgentException('SFTP user not found.');
        }

        return $label;
    }

    public function createSftpUser(): void
    {
        $this->act(function () {
            $password = $this->sfPassword;
            $generated = false;
            if ($password === '' && ($this->sftpInfo['password_auth'] ?? true)) {
                $password = Str::random(18) . '1a';
                $generated = true;
            }
            $r = $this->agent('/v1/sftp/create', [
                'label' => strtolower(trim($this->sfLabel)),
                'path' => trim($this->sfPath, " /\t\n"),
                'readonly' => $this->sfReadonly,
                'password' => $password,
            ], 120);
            $this->secretLabel = 'SFTP user ' . ($r['name'] ?? '') . ' — password' . ($generated ? ' (generated)' : '') . ', shown once:';
            $this->secret = $password;
            $this->sfLabel = $this->sfPassword = $this->sfPath = '';
            $this->sfReadonly = false;
            $this->flash = 'SFTP user created. You can also add an SSH key to it.';
            $this->loadSftp();
        }, 'sftp', 12);
    }

    public function setSftpPassword(string $label, string $password): void
    {
        $this->act(function () use ($label, $password) {
            $this->agent('/v1/sftp/password', ['label' => $this->sftpLabelOrFail($label), 'password' => $password], 60);
            $this->flash = 'Password changed. Existing connections of that user were closed.';
            $this->loadSftp();
        }, 'sftp', 20);
    }

    public function clearSftpPassword(string $label): void
    {
        $this->act(function () use ($label) {
            $this->agent('/v1/sftp/password', ['label' => $this->sftpLabelOrFail($label), 'clear' => true], 60);
            $this->flash = 'Password login removed; only SSH keys work for this user now.';
            $this->loadSftp();
        }, 'sftp', 20);
    }

    public function changeSftpFolder(string $label, string $path): void
    {
        $this->act(function () use ($label, $path) {
            $this->agent('/v1/sftp/update', ['label' => $this->sftpLabelOrFail($label), 'path' => trim($path, " /\t\n")], 90);
            $this->flash = 'Folder changed. Existing connections were closed.';
            $this->loadSftp();
        }, 'sftp', 20);
    }

    public function setSftpReadonly(string $label, bool $readonly): void
    {
        $this->act(function () use ($label, $readonly) {
            $this->agent('/v1/sftp/update', ['label' => $this->sftpLabelOrFail($label), 'readonly' => $readonly], 90);
            $this->flash = $readonly ? 'This user can now only read files.' : 'This user can read and write files.';
            $this->loadSftp();
        }, 'sftp', 20);
    }

    public function setSftpEnabled(string $label, bool $enabled): void
    {
        $this->act(function () use ($label, $enabled) {
            $this->agent('/v1/sftp/update', ['label' => $this->sftpLabelOrFail($label), 'enabled' => $enabled], 60);
            $this->flash = $enabled ? 'SFTP user enabled.' : 'SFTP user disabled and disconnected.';
            $this->loadSftp();
        }, 'sftp', 20);
    }

    public function startSftpKey(string $label): void
    {
        $this->act(function () use ($label) {
            $this->sfKeyFor = $this->sftpLabelOrFail($label);
            $this->sfKeyText = '';
        });
    }

    public function saveSftpKey(): void
    {
        $this->act(function () {
            if ($this->sfKeyFor === null) {
                return;
            }
            $this->agent('/v1/sftp/key_add', ['label' => $this->sfKeyFor, 'key' => $this->sfKeyText], 60);
            $this->flash = 'SSH key added.';
            $this->loadSftp();
        }, 'sftp', 20);
    }

    public function removeSftpKey(string $label, string $fingerprint): void
    {
        $this->act(function () use ($label, $fingerprint) {
            $this->agent('/v1/sftp/key_remove', ['label' => $this->sftpLabelOrFail($label), 'fingerprint' => $fingerprint], 60);
            $this->flash = 'SSH key removed.';
            $this->loadSftp();
        }, 'sftp', 20);
    }

    public function deleteSftpUser(string $label): void
    {
        $this->act(function () use ($label) {
            $this->agent('/v1/sftp/delete', ['label' => $this->sftpLabelOrFail($label)], 120);
            $this->flash = 'SFTP user deleted. Your files were not touched.';
            $this->loadSftp();
        }, 'sftp', 20);
    }

    public function loadSftpLog(): void
    {
        $this->act(function () {
            $this->sftpLogLines = $this->agent('/v1/sftp/log', ['lines' => 100], 60)['lines'] ?? [];
            if ($this->sftpLogLines === []) {
                $this->flash = 'No recent login activity for your SFTP users.';
            }
        }, 'sftplog', 10);
    }

    // ------------------------------------------------------------------- dns
    private function loadDns(): void
    {
        $this->dnsInfo = $this->agent('/v1/dns/zones');
        if ($this->dnsZone !== null && !collect($this->dnsInfo['zones'] ?? [])->contains('zone', $this->dnsZone)) {
            $this->dnsZone = null;
        }
        if ($this->dnsZone !== null) {
            $this->loadZone();
        }
    }

    private function loadZone(): void
    {
        $data = $this->agent('/v1/dns/records', ['domain' => $this->dnsZone]);
        $this->dnsRecords = $data['records'] ?? [];
        $this->dnsHistory = $data['history'] ?? [];
    }

    private function resetRecordForm(): void
    {
        $this->dnsEditId = null;
        $this->dnsType = 'A';
        $this->dnsName = '@';
        $this->dnsTtl = '3600';
        $this->dnsValue = $this->dnsPriority = '';
    }

    public function openZone(string $zone): void
    {
        if (!collect($this->dnsInfo['zones'] ?? [])->contains('zone', $zone)) {
            return;
        }
        $this->flash = $this->error = null;
        $this->dnsZone = $zone;
        $this->dnsExport = null;
        $this->dnsMail = $this->dnsProp = [];
        $this->resetRecordForm();
        $this->act(fn () => $this->loadZone());
    }

    public function closeZone(): void
    {
        $this->dnsZone = null;
        $this->dnsExport = null;
        $this->dnsMail = $this->dnsProp = [];
    }

    public function createZone(string $domain): void
    {
        $this->act(function () use ($domain) {
            $this->agent('/v1/dns/zone_create', ['domain' => $domain], 90);
            $this->flash = 'DNS zone created for ' . $domain . '. Set the nameservers at your registrar to the ones shown above.';
            $this->loadDns();
            $this->openZone($domain);
        }, 'dns', 20);
    }

    public function deleteZone(string $zone): void
    {
        $this->act(function () use ($zone) {
            $this->agent('/v1/dns/zone_delete', ['domain' => $zone], 90);
            $this->dnsZone = null;
            $this->flash = 'DNS zone for ' . $zone . ' deleted.';
            $this->loadDns();
        }, 'dns', 20);
    }

    public function saveRecord(): void
    {
        $this->act(function () {
            if ($this->dnsZone === null) {
                return;
            }
            $payload = [
                'domain' => $this->dnsZone,
                'name' => trim($this->dnsName) !== '' ? trim($this->dnsName) : '@',
                'type' => $this->dnsType,
                'ttl' => (int) $this->dnsTtl,
                'value' => trim($this->dnsValue),
                'priority' => trim($this->dnsPriority),
            ];
            if ($this->dnsEditId !== null) {
                $this->agent('/v1/dns/record_update', $payload + ['id' => $this->dnsEditId], 90);
                $this->flash = 'Record updated.';
            } else {
                $this->agent('/v1/dns/record_add', $payload, 90);
                $this->flash = 'Record added. Changes can take a while to reach everyone because of caching.';
            }
            $this->resetRecordForm();
            $this->loadZone();
        }, 'dnsrec', 40);
    }

    public function editRecord(string $id): void
    {
        $rec = collect($this->dnsRecords)->firstWhere('id', $id);
        if (!$rec) {
            return;
        }
        $this->dnsEditId = $id;
        $this->dnsType = (string) $rec['type'];
        $this->dnsName = (string) $rec['name'];
        $this->dnsTtl = (string) $rec['ttl'];
        $this->dnsValue = (string) $rec['value'];
        $this->dnsPriority = '';
    }

    public function cancelRecordEdit(): void
    {
        $this->resetRecordForm();
    }

    public function deleteRecord(string $id): void
    {
        $this->act(function () use ($id) {
            $this->agent('/v1/dns/record_delete', ['domain' => $this->dnsZone, 'id' => $id], 90);
            $this->flash = 'Record deleted.';
            $this->loadZone();
        }, 'dnsrec', 40);
    }

    public function exportZone(): void
    {
        $this->act(fn () => $this->dnsExport = (string) ($this->agent('/v1/dns/export', ['domain' => $this->dnsZone])['text'] ?? ''), 'dns', 20);
    }

    public function importZone(): void
    {
        $this->act(function () {
            $r = $this->agent('/v1/dns/import', [
                'domain' => $this->dnsZone,
                'text' => $this->dnsImportText,
                'replace' => $this->dnsImportReplace,
            ], 120);
            $skipped = $r['skipped'] ?? [];
            $this->flash = ($r['added'] ?? 0) . ' record(s) imported.' . ($skipped !== [] ? ' Skipped: ' . implode('; ', array_slice($skipped, 0, 3)) . (count($skipped) > 3 ? '…' : '') : '');
            $this->dnsImportText = '';
            $this->loadZone();
        }, 'dns', 10);
    }

    public function mailHelper(bool $apply = false): void
    {
        $this->act(function () use ($apply) {
            $r = $this->agent('/v1/dns/mail_helper', ['domain' => $this->dnsZone, 'apply' => $apply], 90);
            if ($apply) {
                $this->flash = ($r['added'] ?? 0) . ' mail record(s) added.';
                $this->loadZone();
                $r = $this->agent('/v1/dns/mail_helper', ['domain' => $this->dnsZone]);
            }
            $this->dnsMail = $r;
        }, 'dns', 20);
    }

    public function checkPropagation(string $name, string $type): void
    {
        $this->act(function () use ($name, $type) {
            $this->dnsProp = $this->agent('/v1/dns/propagation', ['domain' => $this->dnsZone, 'name' => $name, 'type' => $type], 60);
        }, 'dnsprop', 12);
    }

    // ------------------------------------------------------------------- ssl
    private function loadSsl(): void
    {
        $this->sslInfo = $this->agent('/v1/ssl/status', [], 90);
        $first = $this->sslInfo['domains'][0]['domain'] ?? '';
        if ($this->sslDomain === '' || !collect($this->sslInfo['domains'] ?? [])->contains('domain', $this->sslDomain)) {
            $this->sslDomain = $first;
        }
    }

    public function installCustomSsl(): void
    {
        $this->act(function () {
            $this->agent('/v1/ssl/custom', [
                'domain' => $this->sslDomain,
                'cert' => $this->sslCert,
                'key' => $this->sslKey,
                'chain' => $this->sslChain,
            ], 120);
            $this->sslCert = $this->sslKey = $this->sslChain = '';
            $this->flash = 'Custom certificate installed for ' . $this->sslDomain . '. You are responsible for renewing it before it expires.';
            $this->loadSsl();
        }, 'ssl', 6);
    }

    public function removeCustomSsl(string $domain): void
    {
        $this->act(function () use ($domain) {
            $this->agent('/v1/ssl/custom_remove', ['domain' => $domain], 120);
            $this->flash = 'Custom certificate removed from ' . $domain . '. You can issue a free certificate again.';
            $this->loadSsl();
        }, 'ssl', 6);
    }

    public function diagnoseSsl(string $domain): void
    {
        $this->act(function () use ($domain) {
            $r = $this->agent('/v1/ssl/diagnose', ['domain' => $domain], 90);
            $this->sslDiag = ['domain' => $domain, 'checks' => $r['checks'] ?? []];
        }, 'ssl', 10);
    }

    // -------------------------------------------------------------- security
    private function loadSecurity(): void
    {
        $this->protRules = $this->agent('/v1/protect/list')['rules'] ?? [];
        $this->malwareInfo = [];
        $this->siteReport = [];
        $this->caps = $this->caps ?: $this->capabilities();
        if ((int) ($this->caps['api'] ?? 1) >= 8) {
            $this->malwareInfo = $this->agent('/v1/malware/status');
        }
        $this->domains = $this->agent('/v1/domains/list')['domains'] ?? [];
        if ($this->protDomain === '' || !collect($this->domains)->contains('domain', $this->protDomain)) {
            $this->protDomain = $this->domains[0]['domain'] ?? '';
        }
    }

    public function addProtect(): void
    {
        $this->act(function () {
            $this->agent('/v1/protect/set', [
                'domain' => $this->protDomain,
                'path' => trim($this->protPath),
                'username' => trim($this->protUser),
                'password' => $this->protPass,
            ], 90);
            $this->flash = 'Folder protected. Visitors now need this user name and password.';
            $this->protUser = $this->protPass = '';
            $this->loadSecurity();
        }, 'prot', 20);
    }

    public function removeProtect(string $id, string $username = ''): void
    {
        $this->act(function () use ($id, $username) {
            $this->agent('/v1/protect/remove', ['id' => $id, 'username' => $username], 90);
            $this->flash = $username !== '' ? 'User removed.' : 'Protection removed.';
            $this->loadSecurity();
        }, 'prot', 20);
    }

    // ------------------------------------------------------------- logs/stats
    private function loadLogs(): void
    {
        $this->logList = $this->agent('/v1/logs/list')['logs'] ?? [];
        $this->domains = $this->agent('/v1/domains/list')['domains'] ?? [];
        if ($this->statsDomain === '' || !collect($this->domains)->contains('domain', $this->statsDomain)) {
            $this->statsDomain = $this->domains[0]['domain'] ?? '';
        }
        if ($this->logOpen !== null) {
            $this->readLog();
        }
    }

    private function readLog(): void
    {
        $r = $this->agent('/v1/logs/tail', [
            'source' => $this->logOpen['source'],
            'name' => $this->logOpen['name'],
            'lines' => 300,
            'filter' => trim($this->logFilter),
        ], 60);
        $this->logLines = $r['lines'] ?? [];
    }

    public function openLog(string $source, string $name): void
    {
        $this->act(function () use ($source, $name) {
            if (!collect($this->logList)->contains(fn ($l) => $l['source'] === $source && $l['name'] === $name)) {
                throw new AgentException('Log not found.');
            }
            $this->logOpen = ['source' => $source, 'name' => $name];
            $this->readLog();
        }, 'logs', 40);
    }

    public function reloadLog(): void
    {
        $this->act(function () {
            if ($this->logOpen !== null) {
                $this->readLog();
            }
        }, 'logs', 40);
    }

    public function closeLog(): void
    {
        $this->logOpen = null;
        $this->logLines = [];
    }

    public function clearLog(): void
    {
        $this->act(function () {
            if ($this->logOpen === null) {
                return;
            }
            $this->agent('/v1/logs/clear', $this->logOpen, 60);
            $this->flash = 'Log cleared.';
            $this->loadLogs();
        }, 'logs', 10);
    }

    public function loadStats(): void
    {
        $this->act(function () {
            $this->stats = $this->agent('/v1/stats/summary', ['domain' => $this->statsDomain, 'days' => (int) $this->statsDays], 120);
        }, 'stats', 10);
    }

    public function loadDomainUsage(): void
    {
        $this->act(function () {
            $this->domainUsage = $this->agent('/v1/stats/domains', [], 180)['domains'] ?? [];
        }, 'stats', 6);
    }

    public function fetchRemote(string $name): void
    {
        $this->act(function () use ($name) {
            if (!collect($this->remoteBackups)->contains('name', $name)) {
                throw new AgentException('Remote backup not found.');
            }
            $this->agent('/v1/backups/remote_fetch', ['name' => $name], 3600);
            $this->flash = 'Copied back to the server. You can now verify or restore it.';
            $this->loadBackups();
        }, 'backup', 6);
    }

    public function deleteRemote(string $name): void
    {
        $this->act(function () use ($name) {
            $this->agent('/v1/backups/remote_delete', ['name' => $name], 120);
            $this->flash = 'Remote copy deleted.';
            $this->loadBackups();
        }, 'backup', 12);
    }

    // ------------------------------------------------------------------ apps
    private function loadApps(): void
    {
        $this->domains = $this->agent('/v1/domains/list')['domains'] ?? [];
        $this->gitInfo = $this->agent('/v1/git/list');
        $this->appsInfo = [];
        if ((int) ($this->caps['api'] ?? 1) >= 4) {
            $this->appsInfo = $this->agent('/v1/apps/list', [], 60);
        }
        $usable = collect($this->domains)->filter(fn ($d) => empty($d['redirect']));
        if ($this->wpDomain === '' || !$usable->contains('domain', $this->wpDomain)) {
            $this->wpDomain = (string) ($usable->first()['domain'] ?? '');
        }
        if ($this->appDomain === '' || !$usable->contains('domain', $this->appDomain)) {
            $this->appDomain = (string) ($usable->first()['domain'] ?? '');
        }
    }

    public function installWordpress(): void
    {
        $this->appResult = $this->appLog = null;
        $this->act(function () {
            $r = $this->agent('/v1/apps/wordpress', [
                'domain' => $this->wpDomain,
                'subdir' => strtolower(trim($this->wpSubdir)),
                'title' => trim($this->wpTitle),
                'admin_user' => trim($this->wpUser),
                'admin_password' => $this->wpPass,
                'admin_email' => strtolower(trim($this->wpEmail)),
                'public' => $this->wpPublic,
            ], 600);
            $this->appResult = ['url' => (string) ($r['url'] ?? ''), 'admin_url' => (string) ($r['admin_url'] ?? ''), 'database' => (string) ($r['database'] ?? '')];
            $this->wpPass = '';
            $this->flash = 'WordPress is installed.';
        }, 'wp', 3);
    }

    public function cloneRepo(): void
    {
        $this->appLog = null;
        $this->act(function () {
            $r = $this->agent('/v1/git/clone', [
                'url' => trim($this->gitUrl),
                'branch' => trim($this->gitBranch) ?: 'main',
                'path' => trim($this->gitPath, " /\t\n"),
                'composer' => $this->gitComposer,
                'token' => trim($this->gitToken),
                'username' => trim($this->gitUser),
            ], 1500);
            $this->gitToken = '';
            $this->flash = 'Repository cloned into ' . ($r['repo']['path'] ?? '') . '.';
            $this->appLog = (string) ($r['composer'] ?? '') ?: null;
            $this->gitUrl = $this->gitPath = '';
            $this->gitInfo = $this->agent('/v1/git/list');
        }, 'git', 6);
    }

    private function repoIdOrFail(string $id): string
    {
        if (!collect($this->gitInfo['repos'] ?? [])->contains('id', $id)) {
            throw new AgentException('Repository not found.');
        }

        return $id;
    }

    public function pullRepo(string $id): void
    {
        $this->appLog = null;
        $this->act(function () use ($id) {
            $r = $this->agent('/v1/git/pull', ['id' => $this->repoIdOrFail($id)], 1500);
            $last = $r['last'] ?? [];
            $this->appLog = (string) ($last['log'] ?? '') ?: null;
            if (!empty($last['ok'])) {
                $this->flash = 'Deployed the latest version. Local changes in that folder were replaced.';
            } else {
                $this->error = 'The update failed — see the output below.';
            }
            $this->gitInfo = $this->agent('/v1/git/list');
        }, 'git', 12);
    }

    public function removeRepo(string $id): void
    {
        $this->act(function () use ($id) {
            $this->agent('/v1/git/remove', ['id' => $this->repoIdOrFail($id)]);
            $this->flash = 'Repository disconnected. The files were kept.';
            $this->gitInfo = $this->agent('/v1/git/list');
        }, 'git', 12);
    }

    public function createHook(string $id): void
    {
        $this->act(function () use ($id) {
            $r = $this->agent('/v1/git/hook_create', ['id' => $this->repoIdOrFail($id)]);
            $this->secretLabel = 'Deploy URL — add it as a push webhook (POST, any content type) in your Git host. It is shown once:';
            $this->secret = url('/hostpanel/hooks/' . $this->serviceId . '/' . $id . '/' . ($r['token'] ?? ''));
            $this->gitInfo = $this->agent('/v1/git/list');
        }, 'git', 12);
    }

    public function removeHook(string $id): void
    {
        $this->act(function () use ($id) {
            $this->agent('/v1/git/hook_remove', ['id' => $this->repoIdOrFail($id)]);
            $this->flash = 'Deploy hook turned off.';
            $this->gitInfo = $this->agent('/v1/git/list');
        }, 'git', 12);
    }

    public function runComposer(string $action): void
    {
        $this->appLog = null;
        $this->act(function () use ($action) {
            $r = $this->agent('/v1/composer/run', ['path' => trim($this->compPath, " /\t\n"), 'action' => $action], 1500);
            $this->appLog = (string) ($r['log'] ?? '') ?: null;
            if (!empty($r['ok'])) {
                $this->flash = 'Composer ' . $action . ' finished.';
            } else {
                $this->error = 'Composer reported an error — see the output below.';
            }
        }, 'composer', 6);
    }

    private function reloadApps(): void
    {
        $this->appsInfo = $this->agent('/v1/apps/list', [], 60);
        $this->domains = $this->agent('/v1/domains/list')['domains'] ?? [];
    }

    private function appIdOrFail(string $id): string
    {
        if (!collect($this->appsInfo['apps'] ?? [])->contains('id', $id)) {
            throw new AgentException('App not found.');
        }

        return $id;
    }

    public function createApp(): void
    {
        $this->appLog = null;
        $this->act(function () {
            $args = array_values(array_filter(preg_split('/\s+/', trim($this->appArgs)) ?: [], fn ($a) => $a !== ''));
            $r = $this->agent('/v1/apps/create', [
                'name' => strtolower(trim($this->appName)),
                'runtime' => $this->appRuntime,
                'dir' => trim($this->appDir, " /\t\n"),
                'script' => trim($this->appScript),
                'module' => trim($this->appModule),
                'args' => $args,
            ], 120);
            $this->flash = !empty($r['started'])
                ? 'App created and started. Use "Use for domain" to publish it, or "Install packages" first if it needs them.'
                : 'App created but it did not start yet — install its packages and check the log.';
            $this->appName = $this->appScript = $this->appModule = $this->appArgs = '';
            $this->reloadApps();
        }, 'app', 10);
    }

    public function controlApp(string $id, string $action): void
    {
        $this->act(function () use ($id, $action) {
            $this->agent('/v1/apps/control', ['id' => $this->appIdOrFail($id), 'action' => $action], 120);
            $this->flash = 'Done.';
            $this->reloadApps();
        }, 'app', 20);
    }

    public function deleteApp(string $id): void
    {
        $this->act(function () use ($id) {
            $this->agent('/v1/apps/delete', ['id' => $this->appIdOrFail($id)], 120);
            $this->flash = 'App deleted. Its files were kept.';
            $this->appEnvFor = $this->appLogFor = null;
            $this->reloadApps();
        }, 'app', 20);
    }

    public function attachApp(string $id): void
    {
        $this->act(function () use ($id) {
            $this->agent('/v1/apps/attach', ['id' => $this->appIdOrFail($id), 'domain' => $this->appDomain], 120);
            $this->flash = $this->appDomain . ' now shows this app.';
            $this->reloadApps();
        }, 'app', 20);
    }

    public function detachApp(string $domain): void
    {
        $this->act(function () use ($domain) {
            if (!collect($this->domains)->contains('domain', $domain)) {
                throw new AgentException('Domain not found.');
            }
            $this->agent('/v1/apps/attach', ['id' => '', 'domain' => $domain], 120);
            $this->flash = $domain . ' shows its website folder again.';
            $this->reloadApps();
        }, 'app', 20);
    }

    public function editAppEnv(string $id): void
    {
        $this->act(function () use ($id) {
            $app = collect($this->appsInfo['apps'] ?? [])->firstWhere('id', $this->appIdOrFail($id));
            $this->appEnvFor = $id;
            $this->appEnvText = collect($app['env'] ?? [])->map(fn ($v, $k) => $k . '=' . $v)->implode("\n");
        });
    }

    public function saveAppEnv(): void
    {
        $this->act(function () {
            if ($this->appEnvFor === null) {
                return;
            }
            $vars = [];
            foreach (preg_split('/\R/', $this->appEnvText) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (!str_contains($line, '=')) {
                    throw new AgentException('Write each variable as NAME=value, one per line.');
                }
                [$k, $v] = explode('=', $line, 2);
                $vars[trim($k)] = trim($v);
            }
            $this->agent('/v1/apps/env', ['id' => $this->appIdOrFail($this->appEnvFor), 'vars' => (object) $vars], 120);
            $this->flash = 'Variables saved; the app was restarted.';
            $this->appEnvFor = null;
            $this->reloadApps();
        }, 'app', 20);
    }

    public function showAppLog(string $id): void
    {
        $this->act(function () use ($id) {
            $this->appLogFor = $this->appIdOrFail($id);
            $this->appLogLines = $this->agent('/v1/apps/log', ['id' => $id, 'lines' => 200], 60)['lines'] ?? [];
        }, 'applog', 30);
    }

    public function appDeps(string $id): void
    {
        $this->appLog = null;
        $this->act(function () use ($id) {
            $r = $this->agent('/v1/apps/deps', ['id' => $this->appIdOrFail($id)], 1500);
            $this->appLog = (string) ($r['log'] ?? '') ?: null;
            if (!empty($r['ok'])) {
                $this->flash = 'Packages installed. Restart the app to use them.';
            } else {
                $this->error = 'Installing packages failed — see the output below.';
            }
        }, 'appdeps', 6);
    }

    public function addRedirectRow(): void
    {
        if (count($this->webRedirects) < 20) {
            $this->webRedirects[] = ['from' => '', 'to' => '', 'code' => '301'];
        }
    }

    public function addMimeRow(): void
    {
        if (count($this->webMime) < 15) {
            $this->webMime[] = ['ext' => '', 'type' => ''];
        }
    }

    public function saveWebRules(): void
    {
        $this->act(function () {
            if ($this->manageDomain === null) {
                return;
            }
            $this->agent('/v1/domains/web', [
                'domain' => $this->manageDomain,
                'redirects' => array_map(fn ($r) => ['from' => trim((string) ($r['from'] ?? '')), 'to' => trim((string) ($r['to'] ?? '')), 'code' => (int) ($r['code'] ?? 301)], $this->webRedirects),
                'headers' => ['x_frame_options' => $this->hdFrame, 'x_content_type_options' => $this->hdNosniff, 'referrer_policy' => $this->hdReferrer, 'hsts' => $this->hdHsts],
                'cache_days' => (int) $this->webCacheDays,
                'mime' => array_map(fn ($r) => ['ext' => trim((string) ($r['ext'] ?? '')), 'type' => trim((string) ($r['type'] ?? ''))], $this->webMime),
            ], 90);
            $this->flash = 'Web rules saved for ' . $this->manageDomain . '.';
            $this->loadDomains();
        }, 'domain', 20);
    }

    public function saveMaintenance(): void
    {
        $this->act(function () {
            if ($this->manageDomain === null) {
                return;
            }
            $this->agent('/v1/domains/maintenance', [
                'domain' => $this->manageDomain,
                'enabled' => $this->maintOn,
                'message' => trim($this->maintMsg),
                'allow' => $this->lines($this->maintAllow),
            ], 90);
            $this->flash = $this->maintOn ? 'Maintenance mode is ON for ' . $this->manageDomain . ': visitors see the maintenance page.' : 'Maintenance mode is off for ' . $this->manageDomain . '.';
            $this->loadDomains();
        }, 'domain', 20);
    }

    public function saveWildcard(): void
    {
        $this->act(function () {
            if ($this->manageDomain === null) {
                return;
            }
            $this->agent('/v1/domains/wildcard', ['domain' => $this->manageDomain, 'enabled' => $this->wildcardOn], 90);
            $this->flash = $this->wildcardOn ? 'Any name under ' . $this->manageDomain . ' now shows this website (HTTP). Add a * A record in DNS.' : 'Wildcard subdomains turned off.';
            $this->loadDomains();
        }, 'domain', 20);
    }

    public function recheckLimits(): void
    {
        $this->act(function () {
            $r = $this->agent('/v1/accounts/recheck', [], 120);
            $this->flash = empty($r['db_locked']) && empty($r['bandwidth_blocked']) ? 'Everything is within your limits.' : 'Checked. Some limits are still exceeded — see the notices above.';
            $this->loadTab();
        }, 'recheck', 6);
    }

    public function saveDomainPhp(): void
    {
        $this->act(function () {
            if ($this->manageDomain === null) {
                return;
            }
            $this->agent('/v1/domains/php', ['domain' => $this->manageDomain, 'settings' => [
                'memory_limit' => trim($this->dphpMem),
                'upload_max_filesize' => trim($this->dphpUpload),
                'post_max_size' => trim($this->dphpPost),
                'max_execution_time' => trim($this->dphpExec),
                'max_input_vars' => trim($this->dphpVars),
            ]], 90);
            $this->flash = 'PHP values saved for ' . $this->manageDomain . '.';
            $this->loadDomains();
        }, 'domain', 20);
    }

    public function loadUptime(): void
    {
        $this->act(function () {
            $this->uptimeRows = $this->agent('/v1/uptime/summary', ['days' => 7])['domains'] ?? [];
            if ($this->uptimeRows === []) {
                $this->flash = 'No uptime data yet — checks run every 5 minutes.';
            }
        }, 'uptime', 12);
    }

    // -------------------------------------------------------------- activity
    private function loadActivity(): void
    {
        $this->historyItems = $this->agent('/v1/history/list', ['kind' => $this->historyKind, 'limit' => 150])['history'] ?? [];
    }

    public function filterHistory(): void
    {
        $this->act(fn () => $this->loadActivity(), 'load', 60);
    }

    // ---------------------------------------------------------------- render
    public function render()
    {
        $service = Service::with('product.server', 'properties')->find($this->serviceId);
        $settings = \App\Helpers\ExtensionHelper::settingsToArray($service->product->server->settings);

        return view('hostpanel::livewire.service.index', [
            'service' => $service,
            'account' => HostPanel::accountFor($service),
            'limits' => HostPanel::limits($service),
            'isActive' => $service->status === Service::STATUS_ACTIVE,
            'serverIp' => trim((string) ($settings['server_ip'] ?? '')),
            'nameservers' => trim((string) ($settings['nameservers'] ?? '')),
            'webmailUrl' => trim((string) ($settings['webmail_url'] ?? '')),
            'pmaUrl' => trim((string) ($settings['pma_url'] ?? '')),
            'sftpHost' => trim((string) ($settings['sftp_host'] ?? '')) ?: (string) parse_url((string) ($settings['url'] ?? ''), PHP_URL_HOST),
            'sftpPort' => (int) ($settings['sftp_port'] ?? 22) ?: 22,
        ])->layoutData([
            'title' => 'Hosting Panel',
            'sidebar' => true,
        ]);
    }
}
