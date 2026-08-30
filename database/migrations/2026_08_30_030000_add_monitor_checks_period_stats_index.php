<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitor_checks', function (Blueprint $table): void {
            try {
                $table->index(['monitor_id', 'checked_at', 'status', 'response_ms'], 'monitor_checks_period_stats_idx');
            } catch (\Throwable) {
                // index déjà présent
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitor_checks', function (Blueprint $table): void {
            try {
                $table->dropIndex('monitor_checks_period_stats_idx');
            } catch (\Throwable) {
                //
            }
        });
    }
};
