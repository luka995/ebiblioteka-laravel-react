<?php

namespace App\DTOs;

final readonly class ImportLifecycleConfigDTO
{
    public function __construct(
        public string $disk,
        public string $logChannel,
        public string $translationNamespace,
        public string $logEventPrefix,
        public string $logContextKey,
    ) {}
}
