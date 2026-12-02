<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Legacy razlozi su vec prebaceni u `out_of_date` i `unusable`.
        // `reason` je bio samo prelazno polje za vreme migracije.
        Schema::table('book_copy_write_offs', function (Blueprint $table): void {
            $table->dropColumn('reason');
        });
    }

    public function down(): void
    {
        Schema::table('book_copy_write_offs', function (Blueprint $table): void {
            $table->string('reason')->nullable()->after('library_id');
        });

        DB::table('book_copy_write_offs')
            ->where('out_of_date', true)
            ->update(['reason' => 'out_of_date']);

        DB::table('book_copy_write_offs')
            ->whereNull('reason')
            ->where('unusable', true)
            ->update(['reason' => 'unusable']);
    }
};
