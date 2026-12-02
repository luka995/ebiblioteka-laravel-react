<?php

namespace Database\Factories;

use App\Models\BookCopy;
use App\Models\BookCopyConfirmation;
use App\Models\Library;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookCopyConfirmation>
 */
class BookCopyConfirmationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'library_id' => Library::factory(),
            'book_copy_id' => BookCopy::factory(),
            'confirmed_on' => now()->toDateString(),
            'created_by_id' => User::factory(),
        ];
    }

    /**
     * Potvrda za konkretnu kopiju i njenu biblioteku.
     */
    public function forCopy(BookCopy $copy): static
    {
        return $this->state(fn (): array => [
            'library_id' => $copy->library_id,
            'book_copy_id' => $copy->id,
        ]);
    }
}
