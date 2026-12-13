<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('industry_blueprints')) {
            return;
        }

        Schema::create('industry_blueprints', function (Blueprint $table): void {
            $table->id();
            $table->string('blueprint_code', 80);
            $table->string('name', 160);
            $table->string('industry', 60);
            $table->string('company_size', 20);
            $table->unsignedInteger('version')->default(1);
            $table->string('schema_version', 20)->default('1.0');
            $table->jsonb('blueprint_json');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['blueprint_code', 'version'], 'industry_blueprints_code_version_uq');
            $table->index(['industry', 'company_size', 'is_active'], 'industry_blueprints_catalogue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('industry_blueprints');
    }
};
