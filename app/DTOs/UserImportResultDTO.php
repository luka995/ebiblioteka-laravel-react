<?php

namespace App\DTOs;

use App\Models\User;

final readonly class UserImportResultDTO
{
    public function __construct(
        public User $user,
        public bool $created,
        public string $membershipSource,
        public string $barcodeSource,
    ) {}
}
