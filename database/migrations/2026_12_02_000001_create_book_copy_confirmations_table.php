<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_copy_confirmations', function (Blueprint $table): void {
            $table->id();

            // Potvrda ispravnosti je vezana za biblioteku i fizicku jedinicu.
            // Kopija moze imati vise potvrda (legacy `book_copies_confirmed`).
            $table->foreignId('library_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_copy_id')->constrained('book_copies')->cascadeOnDelete();

            $table->date('confirmed_on');

            $table->foreignId('created_by_id')->nullable()->constrained('users')->restrictOnDelete();

            // Soft delete cuva zapis i omogucava istoriju brisanja.
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->restrictOnDelete();

            $table->timestamps();

            $table->index(['library_id', 'confirmed_on']);
            $table->index(['book_copy_id', 'confirmed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_copy_confirmations');
    }
};
