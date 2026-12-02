<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Paymenter\Extensions\Servers\VirtPanel\Exceptions\ProxmoxApiException;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

class ConsoleService
{
    private ProxmoxApiClient $api;

    public function __construct(public readonly Server $server)
    {
        $this->api = $server->api();
    }

    /**
     * Mint a fresh noVNC websocket session for this server.
     *
     * PVE 9.2 (PSA-2026-00014-1): vncproxy always generates a dedicated VNC
     * password — use data.password, falling back to data.ticket on older PVE.
     * The vncticket is passed through verbatim (URL-encoded); tickets are
     * short-lived and bound to the proxy port, so mint one per console session.
     *
     * @return array{ticket: string, port: int, password: string, host: string, wsPort: int, path: string, wsUrl: string, relayed: bool}
     *
     * @throws ProxmoxApiException when the console is disabled for the cluster
     */
    public function ticket(): array
    {
        $cluster = $this->server->cluster;

        if (!$cluster->console_enabled) {
            throw new ProxmoxApiException('Console is disabled for this cluster');
        }

        $data = $this->api->post($this->qemuPath() . '/vncproxy', ['websocket' => 1]);

        if (empty($data['ticket']) || empty($data['port'])) {
            throw new ProxmoxApiException('Invalid vncproxy response from Proxmox', $this->qemuPath() . '/vncproxy');
        }

        $path = 'api2/json/nodes/' . $this->server->node . '/qemu/' . $this->server->vmid
            . '/vncwebsocket?port=' . $data['port'] . '&vncticket=' . rawurlencode($data['ticket']);

        return [
            'ticket' => $data['ticket'],
            'port' => (int) $data['port'],
            'password' => $data['password'] ?? $data['ticket'],
            'host' => $cluster->host,
            'wsPort' => $cluster->port,
            'path' => $path,
            'wsUrl' => $cluster->consoleWsBase() . '/' . $path,
            'relayed' => $cluster->consoleReachableFromBrowser(),
        ];
    }

    private function qemuPath(): string
    {
        return '/nodes/' . $this->server->node . '/qemu/' . $this->server->vmid;
    }
}
