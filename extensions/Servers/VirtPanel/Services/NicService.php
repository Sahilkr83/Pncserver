<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

/**
 * Small helper around the VM's netN config strings
 * ("virtio=BC:24:11:AA:BB:CC,bridge=vmbr0,tag=100,firewall=1,rate=5,link_down=1").
 *
 * Used by traffic throttling (rate=), DDoS auto-protect (link_down=) and the
 * multiple-IP feature (extra NICs).
 */
class NicService
{
    private VmService $vm;

    public function __construct(public readonly Server $server)
    {
        $this->vm = new VmService($server);
    }

    /**
     * Split a netN string into model, mac and the key=value options.
     *
     * @return array{model: string, mac: ?string, options: array<string, string>}|null
     */
    public static function parse(?string $net): ?array
    {
        if (!$net || !str_contains($net, '=')) {
            return null;
        }

        $pieces = explode(',', $net);
        $first = array_shift($pieces);
        [$model, $mac] = array_pad(explode('=', $first, 2), 2, null);

        $options = [];
        foreach ($pieces as $piece) {
            if (str_contains($piece, '=')) {
                [$key, $value] = explode('=', $piece, 2);
                $options[$key] = $value;
            }
        }

        return ['model' => $model, 'mac' => $mac, 'options' => $options];
    }

    /**
     * Rebuild a netN string from parse() output.
     */
    public static function build(array $parsed): string
    {
        $net = $parsed['model'] . (!empty($parsed['mac']) ? '=' . $parsed['mac'] : '');

        foreach ($parsed['options'] as $key => $value) {
            $net .= ',' . $key . '=' . $value;
        }

        return $net;
    }

    /**
     * All netN entries of a VM config, keyed by index.
     *
     * @return array<int, string>
     */
    public static function nics(array $config): array
    {
        $nics = [];

        foreach ($config as $key => $value) {
            if (is_string($value) && preg_match('/^net(\d+)$/', (string) $key, $m)) {
                $nics[(int) $m[1]] = $value;
            }
        }

        ksort($nics);

        return $nics;
    }

    /**
     * Lowest unused NIC index (net1 and up — net0 is the primary).
     */
    public static function nextIndex(array $config): int
    {
        $used = array_keys(self::nics($config));

        for ($i = 1; $i < 32; $i++) {
            if (!in_array($i, $used, true) && !isset($config['ipconfig' . $i])) {
                return $i;
            }
        }

        throw new \RuntimeException('The VM has no free network interface slot left');
    }

    /**
     * Set (or, with null, remove) one option on every NIC and write the VM
     * config once. Returns the previous values per NIC so callers can restore
     * them later.
     *
     * @return array<int, ?string> previous value of $key per NIC index
     */
    public function setOptionOnAll(string $key, ?string $value, ?array $only = null): array
    {
        $config = $this->vm->getConfig();
        $updates = [];
        $previous = [];

        foreach (self::nics($config) as $index => $net) {
            if ($only !== null && !in_array($index, $only, true)) {
                continue;
            }

            $parsed = self::parse($net);
            if (!$parsed) {
                continue;
            }

            $previous[$index] = $parsed['options'][$key] ?? null;

            if ($value === null) {
                unset($parsed['options'][$key]);
            } else {
                $parsed['options'][$key] = $value;
            }

            $updates['net' . $index] = self::build($parsed);
        }

        if ($updates !== []) {
            $this->vm->updateConfig($updates);
        }

        return $previous;
    }

    /**
     * Restore an option from a map captured by setOptionOnAll().
     *
     * @param  array<int, ?string>  $values
     */
    public function restoreOption(string $key, array $values): void
    {
        $config = $this->vm->getConfig();
        $updates = [];

        foreach ($values as $index => $value) {
            $net = $config['net' . $index] ?? null;
            $parsed = self::parse(is_string($net) ? $net : null);

            if (!$parsed) {
                continue;
            }

            if ($value === null || $value === '') {
                unset($parsed['options'][$key]);
            } else {
                $parsed['options'][$key] = $value;
            }

            $updates['net' . $index] = self::build($parsed);
        }

        if ($updates !== []) {
            $this->vm->updateConfig($updates);
        }
    }

    /**
     * Unplug / replug every virtual NIC (the VM keeps running when unplugged).
     */
    public function setLinkDown(bool $down): void
    {
        $this->setOptionOnAll('link_down', $down ? '1' : null);
    }
}
