<?php

namespace Paymenter\Extensions\Others\ControlX\Services;

use Paymenter\Extensions\Others\ControlX\ControlX;
use Paymenter\Extensions\Others\ControlX\Support\Settings;

/**
 * Builds the installer script and the one-line install command.
 *
 * Trust chain: the command pins the SHA-256 of the installer; the installer pins the SHA-256 of the
 * agent archive. Nothing is executed before its hash has been verified.
 */
class InstallerService
{
    public function version(): string
    {
        return ControlX::AGENT_VERSION;
    }

    public function archivePath(): string
    {
        return dirname(__DIR__) . '/agent/dist/controlx-agent-' . $this->version() . '.tar.gz';
    }

    public function archiveSha256(): string
    {
        $path = $this->archivePath();
        if (! is_file($path)) {
            throw new \RuntimeException('Agent package missing: ' . basename($path));
        }

        return hash_file('sha256', $path);
    }

    /** @throws \RuntimeException when the public URL is not HTTPS */
    public function baseUrl(): string
    {
        $url = Settings::baseUrl();
        if (! str_starts_with($url, 'https://')) {
            throw new \RuntimeException('The API base URL must use HTTPS (currently "' . $url . '"). Set APP_URL or the ControlX "API base URL" setting to an https:// address.');
        }

        return $url;
    }

    public function installerUrl(): string
    {
        return $this->baseUrl() . '/controlx/dl/install.sh';
    }

    public function renderInstaller(): string
    {
        $template = file_get_contents(dirname(__DIR__) . '/resources/installer/install.sh.tpl');

        return strtr($template, [
            '@@BASE_URL@@' => $this->baseUrl(),
            '@@AGENT_VERSION@@' => $this->version(),
            '@@AGENT_SHA256@@' => $this->archiveSha256(),
        ]);
    }

    /**
     * The command the admin pastes into the VPS terminal.
     *  - leading space: Ubuntu's default HISTCONTROL=ignoreboth keeps it out of shell history
     *  - token passed as environment variable, so it is not visible in the process list
     *  - installer saved in a private mktemp directory and hash-checked before it is run
     */
    public function installCommand(string $token): string
    {
        $hash = hash('sha256', $this->renderInstaller());

        return ' d=$(mktemp -d) && curl --fail --silent --show-error --proto "=https" --tlsv1.2 -o "$d/install.sh" '
            . escapeshellarg($this->installerUrl())
            . ' && echo "' . $hash . '  $d/install.sh" | sha256sum -c - && sudo CONTROLX_TOKEN=' . escapeshellarg($token)
            . ' bash "$d/install.sh"';
    }
}
