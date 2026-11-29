<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->jsonb('raw_payload');
            $table->jsonb('input_overrides')->nullable();
            $table->unsignedInteger('input_version')->default(1);
            $table->jsonb('resolved_payload')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('jmbg', 13)->nullable();
            $table->string('class_name', 50)->nullable();
            $table->jsonb('tags')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('failure_stage', 20)->nullable();
            $table->string('failure_code', 40)->nullable();
            $table->text('failure_message')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('completed_attempts')->default(0);
            $table->timestamp('processing_requested_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_import_id', 'row_number']);
            $table->index(['user_import_id', 'status', 'row_number']);
            $table->index(['user_import_id', 'username']);
            $table->index(['user_import_id', 'email']);
            $table->index(['user_import_id', 'jmbg']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_import_rows');
    }
};
