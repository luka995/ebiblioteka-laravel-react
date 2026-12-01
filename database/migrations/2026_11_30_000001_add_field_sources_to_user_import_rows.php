<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_import_rows', function (Blueprint $table): void {
            $table->jsonb('field_sources')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_import_rows', function (Blueprint $table): void {
            $table->dropColumn('field_sources');
        });
    }
};
