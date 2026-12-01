<?php

namespace App\DTOs;

use App\Models\User;

final readonly class UserImportResolutionDTO
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $sources
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $inputSources
     */
    public function __construct(
        public array $payload,
        public array $sources,
        public array $input,
        public array $inputSources,
        public ?User $existingUser = null,
    ) {}
}
