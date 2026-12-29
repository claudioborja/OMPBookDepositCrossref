<?php

namespace APP\plugins\importexport\OMPBookDepositCrossref\classes;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDepositTracking extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable(DepositTracker::TABLE)) {
            return;
        }

        Schema::create(DepositTracker::TABLE, static function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('context_id');
            $table->string('batch_id', 100);
            $table->string('filename', 104);
            $table->string('environment', 4);
            $table->string('state', 16);
            $table->string('submission_id', 20)->nullable();
            $table->unsignedSmallInteger('submission_http')->nullable();
            $table->unsignedSmallInteger('lookup_http')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('record_count')->nullable();
            $table->unsignedInteger('success_count')->nullable();
            $table->unsignedInteger('warning_count')->nullable();
            $table->unsignedInteger('failure_count')->nullable();
            $table->mediumText('diagnostics')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('checked_at')->nullable();
            $table->dateTime('next_check_at')->nullable();
            $table->dateTime('checking_until')->nullable();
            $table->unique(['context_id', 'environment', 'batch_id'], 'cr_batch_context_env_uniq');
            $table->index(['state', 'next_check_at'], 'cr_batch_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(DepositTracker::TABLE);
    }
}
