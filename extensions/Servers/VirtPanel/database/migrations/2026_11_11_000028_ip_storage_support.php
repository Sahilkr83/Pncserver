<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IP Storage: an IP may exist without a pool ("not in pool").
 *
 * - ip_pool_id becomes nullable; deleting a pool now keeps its IPs in storage (SET NULL)
 *   instead of deleting them.
 * - `source` remembers where an IP came from (manual / orphan / pool).
 * - an index on `mac` for the duplicate-MAC checks.
 */
return new class extends Migration
{
    private const TABLE = 'ext_virtpanel_ip_addresses';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, 'source')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('source', 20)->nullable()->after('note');
            });
        }

        // Make ip_pool_id nullable. The foreign key keeps the name it was created with
        // (the table was renamed from ext_proxmoxve_*), so look it up instead of guessing.
        $foreign = collect(Schema::getForeignKeys(self::TABLE))
            ->first(fn (array $fk) => in_array('ip_pool_id', $fk['columns'] ?? [], true));

        if ($foreign) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropForeign($foreign['name']));
        }

        Schema::table(self::TABLE, fn (Blueprint $table) => $table->unsignedBigInteger('ip_pool_id')->nullable()->change());

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->foreign('ip_pool_id')->references('id')->on('ext_virtpanel_ip_pools')->nullOnDelete();
        });

        $indexes = collect(Schema::getIndexes(self::TABLE))->pluck('columns')->map(fn ($c) => implode(',', $c));
        if (!$indexes->contains('mac')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->index('mac'));
        }
    }

    public function down(): void
    {
        // Intentionally empty: rows without a pool may exist, so the column cannot be made NOT NULL again.
    }
};
