<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('appliance_task_runs', function (Blueprint $table): void {
            $table->uuid('run_id')->primary();
            $table->string('task_key', 80);
            $table->string('status', 20);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->jsonb('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['task_key', 'started_at'], 'appliance_task_runs_task_started_idx');
            $table->index(['task_key', 'status', 'started_at'], 'appliance_task_runs_task_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appliance_task_runs');
    }
};
