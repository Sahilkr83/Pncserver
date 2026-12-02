<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The extension was renamed from ProxmoxVE to VirtPanel, so every table loses
 * the `ext_proxmoxve_` prefix.
 *
 * The migration *filenames* of 000001-000017 are deliberately left untouched
 * because Laravel records migrations by filename: renaming them would make an
 * existing install try to re-run them. Their contents now create the
 * `ext_virtpanel_*` tables, which covers fresh installs. This migration covers
 * installs that already have the old tables, by renaming them in place.
 *
 * Ordered as 000018 so it runs before 000019, which alters
 * `ext_virtpanel_clusters`.
 */
return new class extends Migration
{
    /** @var array<string, string> old => new */
    private const TABLES = [
        'ext_proxmoxve_clusters' => 'ext_virtpanel_clusters',
        'ext_proxmoxve_nodes' => 'ext_virtpanel_nodes',
        'ext_proxmoxve_templates' => 'ext_virtpanel_templates',
        'ext_proxmoxve_ip_pools' => 'ext_virtpanel_ip_pools',
        'ext_proxmoxve_servers' => 'ext_virtpanel_servers',
        'ext_proxmoxve_ip_addresses' => 'ext_virtpanel_ip_addresses',
        'ext_proxmoxve_tasks' => 'ext_virtpanel_tasks',
        'ext_proxmoxve_ovh_accounts' => 'ext_virtpanel_ovh_accounts',
        'ext_proxmoxve_ovh_purchases' => 'ext_virtpanel_ovh_purchases',
        'ext_proxmoxve_ip_rotation_requests' => 'ext_virtpanel_ip_rotation_requests',
        'ext_proxmoxve_settings' => 'ext_virtpanel_settings',
        'ext_proxmoxve_user_preferences' => 'ext_virtpanel_user_preferences',
    ];

    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach (self::TABLES as $old => $new) {
            // no-op on a fresh install, where the creates already made the new name
            if (Schema::hasTable($old) && !Schema::hasTable($new)) {
                Schema::rename($old, $new);
            }
        }

        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach (self::TABLES as $old => $new) {
            if (Schema::hasTable($new) && !Schema::hasTable($old)) {
                Schema::rename($new, $old);
            }
        }

        Schema::enableForeignKeyConstraints();
    }
};
