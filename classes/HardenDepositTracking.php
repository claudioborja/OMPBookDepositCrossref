<?php

namespace APP\plugins\importexport\OMPBookDepositCrossref\classes;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class HardenDepositTracking extends Migration
{
    public function up(): void
    {
        (new CreateDepositTracking())->up();

        if (!Schema::hasColumn(DepositTracker::TABLE, 'ownership_verified')) {
            Schema::table(DepositTracker::TABLE, static function (Blueprint $table) {
                $table->boolean('ownership_verified')->default(false);
            });
        }

        // These fields can only be set by a deposit initiated in this press.
        DB::table(DepositTracker::TABLE)->where('ownership_verified', false)
            ->where(static fn (Builder $query) => $query->whereNotNull('submission_http')->orWhere('state', 'sending'))
            ->update(['ownership_verified' => true]);

        if (!Schema::hasTable(DepositTracker::PRESS_TABLE)) {
            Schema::create(DepositTracker::PRESS_TABLE, static function (Blueprint $table) {
                $table->unsignedBigInteger('context_id')->primary();
                $table->dateTime('last_automatic_at')->nullable();
                $table->dateTime('next_manual_at')->nullable();
            });
        }

        // Legacy plaintext is no longer used. Keep the current encrypted settings.
        DB::table('plugin_settings')->whereIn('plugin_name', ['ompbookdepositcrossref', 'ompbookdepositcrossrefplugin'])
            ->where('setting_name', 'crossrefLoginPasswd')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists(DepositTracker::PRESS_TABLE);
        if (Schema::hasColumn(DepositTracker::TABLE, 'ownership_verified')) {
            Schema::table(DepositTracker::TABLE, static fn (Blueprint $table) => $table->dropColumn('ownership_verified'));
        }
    }
}
