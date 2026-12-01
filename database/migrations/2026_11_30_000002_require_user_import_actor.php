<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_imports', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
        });

        Schema::table('user_imports', function (Blueprint $table): void {
            // Svaki uvoz korisnika mora imati aktora koji ga je pokrenuo.
            // Nalog aktora se ne sme trajno obrisati dok postoje njegovi
            // uvozi; soft delete je dozvoljen i actor ostaje sačuvan.
            $table->foreignId('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_imports', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
        });

        Schema::table('user_imports', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }
};
