<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('workspace_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('route_name', 180);
            $table->string('label', 120);
            $table->timestamps();
            $table->unique(['company_id', 'user_id', 'route_name'], 'workspace_favorite_user_route_unique');
            $table->index(['company_id', 'user_id', 'created_at'], 'workspace_favorite_company_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_favorites');
    }
};
