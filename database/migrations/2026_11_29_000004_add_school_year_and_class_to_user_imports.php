<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_imports', function (Blueprint $table): void {
            // Aktivna školska godina u trenutku upload-a. Čuva se kao
            // snapshot da odeljenja ne bi završila u pogrešnoj godini ako se
            // aktivna godina promeni dok uvoz čeka obradu.
            $table->foreignId('school_year_id')
                ->nullable()
                ->constrained('school_years')
                ->restrictOnDelete();
            $table->index(['library_id', 'school_year_id']);
        });

        Schema::table('user_import_rows', function (Blueprint $table): void {
            // Popunjava se tek nakon uspešnog upisa u odeljenje.
            $table->foreignId('class_id')
                ->nullable()
                ->constrained('classes')
                ->nullOnDelete();
            // Barkod dodeljen novom korisniku ili preuzet od postojećeg naloga.
            $table->string('bar_code', 32)->nullable();

            $table->index('class_id');
            $table->index(['user_import_id', 'bar_code']);
        });
    }

    public function down(): void
    {
        Schema::table('user_import_rows', function (Blueprint $table): void {
            $table->dropIndex(['user_import_id', 'bar_code']);
            $table->dropIndex(['class_id']);
            $table->dropConstrainedForeignId('class_id');
            $table->dropColumn('bar_code');
        });

        Schema::table('user_imports', function (Blueprint $table): void {
            $table->dropIndex(['library_id', 'school_year_id']);
            $table->dropConstrainedForeignId('school_year_id');
        });
    }
};
