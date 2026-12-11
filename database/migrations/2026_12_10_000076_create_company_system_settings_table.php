<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('company_system_settings',function(Blueprint $t){
  $t->id(); $t->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
  $t->jsonb('settings'); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
  $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
 });}
 public function down(): void { Schema::dropIfExists('company_system_settings'); }
};