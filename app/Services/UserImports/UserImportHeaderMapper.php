<?php

namespace App\Services\UserImports;

use App\DTOs\ExcelImportHeaderMapDTO;
use App\Enums\UserImportFailureEnum;
use App\Exceptions\UserImportFileException;
use App\Support\Text;

class UserImportHeaderMapper
{
    private const ALIASES = [
        'first_name' => ['ime', 'first name', 'ime ucenika', 'ime korisnika'],
        'last_name' => ['prezime', 'last name', 'prezime ucenika', 'prezime korisnika'],
        'username' => ['korisnicko ime', 'username', 'user name'],
        'email' => ['email', 'e mail', 'imejl', 'email adresa'],
        'jmbg' => ['jmbg', 'jedinstveni maticni broj gradjana', 'maticni broj'],
        'address' => ['adresa', 'address', 'ulica i broj'],
        'city' => ['mesto', 'grad', 'city', 'place'],
        'post_code' => ['postanski broj', 'post code', 'postcode', 'zip'],
        'class' => ['odeljenje', 'class', 'class name'],
        'tags' => ['tagovi', 'oznake', 'tags'],
    ];

    /** @var array<string, string> */
    private array $aliases = [];

    public function __construct()
    {
        foreach (self::ALIASES as $field => $aliases) {
            foreach ($aliases as $alias) {
                $this->aliases[Text::labelKey($alias)] = $field;
            }
        }
    }

    /**
     * @return list<string>
     */
    public function fields(): array
    {
        return array_keys(self::ALIASES);
    }

    /**
     * @param  array<int, string|null>  $headers
     */
    public function map(array $headers, int $rowNumber, string $sheetName): ?ExcelImportHeaderMapDTO
    {
        $columns = [];
        $duplicate = false;

        foreach ($headers as $index => $header) {
            $field = $this->aliases[Text::labelKey($header)] ?? null;

            if ($field !== null) {
                $duplicate = $duplicate || isset($columns[$field]);
                $columns[$field] = $index;
            }
        }

        if (! isset($columns['first_name'], $columns['last_name'], $columns['username'])) {
            return null;
        }

        if ($duplicate) {
            throw new UserImportFileException(UserImportFailureEnum::DuplicateHeaders);
        }

        return new ExcelImportHeaderMapDTO($sheetName, $rowNumber, $headers, $columns);
    }
}
