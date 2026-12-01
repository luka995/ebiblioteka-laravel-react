<?php

namespace App\Services\UserImports;

use App\DTOs\ExcelImportHeaderMapDTO;
use App\DTOs\UserImportRowDataDTO;
use App\Enums\UserImportFailureEnum;
use App\Services\ExcelImports\ExcelCellNormalizer;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;

class UserImportRowPayloadMapper
{
    public function __construct(private readonly ExcelCellNormalizer $cellsNormalizer) {}

    /**
     * @param  array<int, Cell>  $cells
     */
    public function map(
        array $cells,
        int $rowNumber,
        ExcelImportHeaderMapDTO $header,
        bool $requireIdentity = true,
    ): ?UserImportRowDataDTO {
        $payload = [];
        $invalidField = null;
        $hasData = false;

        foreach ($header->columnMap as $field => $index) {
            $cell = $cells[$index] ?? null;
            $value = $cell?->getValue();
            $hasData = $hasData || ($value !== null && $value !== '');
            $text = $this->cellsNormalizer->text($value);

            if ($cell instanceof FormulaCell || ($value !== null && ! is_string($value) && ! is_int($value) && ! is_float($value))) {
                $invalidField ??= $field;
                $payload[$field] = $text;

                continue;
            }

            $payload[$field] = $text;

            if ($field === 'tags') {
                $payload[$field] = $this->tags($text);

                foreach ($payload[$field] as $tag) {
                    if (mb_strlen($tag) > 255) {
                        $invalidField ??= $field;
                    }
                }
            } elseif ($field === 'email' && $text !== null) {
                $payload[$field] = mb_strtolower($text, 'UTF-8');

                if (mb_strlen($payload[$field]) > 255 || ! filter_var($payload[$field], FILTER_VALIDATE_EMAIL)) {
                    $invalidField ??= $field;
                }
            } elseif ($field === 'username' && $text !== null) {
                if (mb_strlen($text) > 255 || ! preg_match('/^[a-zA-Z0-9_.-]+$/', $text)) {
                    $invalidField ??= $field;
                }
            } elseif ($field === 'jmbg' && $text !== null) {
                if (! preg_match('/^\d{13}$/', $text)) {
                    $invalidField ??= $field;
                }
            } elseif ($text !== null) {
                $maxLength = match ($field) {
                    'first_name', 'last_name', 'address', 'city' => 255,
                    'post_code' => 20,
                    'class' => 50,
                    default => 255,
                };

                if (mb_strlen($text) > $maxLength) {
                    $invalidField ??= $field;
                }
            }
        }

        if (! $hasData || ($invalidField === null && $this->isEmpty($payload))) {
            return null;
        }

        $failure = null;
        $failureField = null;

        if ($requireIdentity && ! filled($payload['first_name'] ?? null)) {
            $failure = UserImportFailureEnum::MissingFirstName;
            $failureField = 'first_name';
        } elseif ($requireIdentity && ! filled($payload['last_name'] ?? null)) {
            $failure = UserImportFailureEnum::MissingLastName;
            $failureField = 'last_name';
        } elseif ($requireIdentity && ! filled($payload['username'] ?? null)) {
            $failure = UserImportFailureEnum::MissingUsername;
            $failureField = 'username';
        } elseif ($invalidField !== null) {
            $failure = match ($invalidField) {
                'email' => UserImportFailureEnum::InvalidEmail,
                'username' => UserImportFailureEnum::InvalidUsername,
                'jmbg' => UserImportFailureEnum::InvalidJmbg,
                default => UserImportFailureEnum::InvalidFieldValue,
            };
            $failureField = $invalidField;
        }

        return new UserImportRowDataDTO($rowNumber, $payload, $failure, $failureField);
    }

    /**
     * @return list<string>
     */
    private function tags(?string $text): array
    {
        if ($text === null) {
            return [];
        }

        $tags = [];
        $seen = [];

        foreach (preg_split('/[,;]/u', $text) ?: [] as $tag) {
            $tag = trim((string) preg_replace('/\s+/u', ' ', $tag));

            if ($tag === '') {
                continue;
            }

            $key = mb_strtolower($tag, 'UTF-8');

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $tags[] = $tag;
        }

        return $tags;
    }

    /**
     * @param  array<string, string|list<string>|null>  $payload
     */
    private function isEmpty(array $payload): bool
    {
        foreach ($payload as $value) {
            if ($value !== null && $value !== []) {
                return false;
            }
        }

        return true;
    }
}
