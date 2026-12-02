<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('book_copy_write_offs', function (Blueprint $table): void {
            // Legacy `outOfDate` i `unusable` su bili nezavisni flagovi na
            // kopiji; ovde se cuvaju na otpisu i mogu biti istovremeno true.
            $table->boolean('out_of_date')->default(false)->after('reason');
            $table->boolean('unusable')->default(false)->after('out_of_date');
        });

        DB::table('book_copy_write_offs')
            ->where('reason', 'out_of_date')
            ->update(['out_of_date' => true]);

        DB::table('book_copy_write_offs')
            ->where('reason', 'unusable')
            ->update(['unusable' => true]);
    }

    public function down(): void
    {
        Schema::table('book_copy_write_offs', function (Blueprint $table): void {
            $table->dropColumn(['out_of_date', 'unusable']);
        });
    }
};
