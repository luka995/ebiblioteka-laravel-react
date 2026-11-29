<?php

use App\DTOs\ExcelImportHeaderMapDTO;
use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\UserImportFailureEnum;
use App\Exceptions\UserImportFileException;
use App\Services\ExcelImports\ExcelCellNormalizer;
use App\Services\ExcelImports\ExcelImportReader;
use App\Services\UserImports\UserImportCredentialsService;
use App\Services\UserImports\UserImportHeaderMapper;
use App\Services\UserImports\UserImportMapper;
use App\Services\UserImports\UserImportRowPayloadMapper;
use OpenSpout\Common\Entity\Cell;

function userImportHeaderMap(array $headers): ExcelImportHeaderMapDTO
{
    $header = (new UserImportHeaderMapper)->map($headers, 14, 'Uvoz');

    expect($header)->not->toBeNull();

    return $header;
}

function userImportPayloadMapper(): UserImportRowPayloadMapper
{
    return new UserImportRowPayloadMapper(new ExcelCellNormalizer);
}

/**
 * @param  array<int, mixed>  $values
 * @return array<int, Cell>
 */
function userImportCells(array $values): array
{
    return array_map(fn (mixed $value): Cell => Cell::fromValue($value), $values);
}

test('user import enum options use labels from the selected locale', function (string $locale) {
    app()->setLocale($locale);
    $userTranslations = require lang_path($locale.'/user_imports.php');
    $importTranslations = require lang_path($locale.'/imports.php');

    foreach ([
        ImportStatusEnum::class => [$importTranslations, 'status'],
        ImportRowStatusEnum::class => [$importTranslations, 'row_status'],
        ImportFailureStageEnum::class => [$importTranslations, 'failure_stages'],
        UserImportFailureEnum::class => [$userTranslations, 'failures'],
    ] as $enum => [$enumTranslations, $group]) {
        $expected = [];

        foreach ($enum::cases() as $case) {
            $expected[$case->value] = $enumTranslations[$group][$case->value];
        }

        expect($enum::toArrayWithValue())->toBe($expected);
    }
})->with(['en', 'sr-Latn', 'sr-Cyrl']);

test('header mapper recognizes the template columns and english aliases', function (array $headers) {
    $header = userImportHeaderMap($headers);

    expect($header->rowNumber)->toBe(14)
        ->and($header->sheetName)->toBe('Uvoz')
        ->and($header->columnMap)->toBe([
            'first_name' => 0,
            'last_name' => 1,
            'username' => 2,
            'email' => 3,
            'jmbg' => 4,
            'address' => 5,
            'city' => 6,
            'post_code' => 7,
            'class' => 8,
            'tags' => 9,
        ]);
})->with([
    'serbian template headers' => [[
        'Ime', 'Prezime', 'Korisničko ime', 'Email', 'JMBG',
        'Adresa', 'Mesto', 'Poštanski broj', 'Odeljenje', 'Tagovi',
    ]],
    'english and diacritic aliases' => [[
        'First name', 'Last name', 'Username', 'E-mail', 'JMBG',
        'Address', 'City', 'Post code', 'Class', 'Tags',
    ]],
    'cyrillic aliases' => [[
        'Име', 'Презиме', 'Корисничко име', 'Email', 'ЈМБГ',
        'Адреса', 'Место', 'Поштански број', 'Одељење', 'Тагови',
    ]],
]);

test('header mapper ignores unknown columns and supports required columns only', function () {
    $header = userImportHeaderMap(['Napomena', 'Ime', 'Prezime', 'Korisničko ime', 'Tagovi']);

    expect($header->columnMap)->toBe([
        'first_name' => 1,
        'last_name' => 2,
        'username' => 3,
        'tags' => 4,
    ]);
});

test('header mapper requires first, last and username columns', function (array $headers) {
    expect((new UserImportHeaderMapper)->map($headers, 14, 'Uvoz'))->toBeNull();
})->with([
    'only first name' => [['Ime', 'Email']],
    'only last name' => [['Prezime', 'Email']],
    'missing username' => [['Ime', 'Prezime', 'Email']],
    'no name columns' => [['Email', 'JMBG']],
]);

test('header mapper rejects duplicate recognized columns', function () {
    $headers = ['Ime', 'Prezime', 'Korisničko ime', 'Email', 'E-mail'];

    expect(fn () => (new UserImportHeaderMapper)->map($headers, 14, 'Uvoz'))
        ->toThrow(UserImportFileException::class);

    try {
        (new UserImportHeaderMapper)->map($headers, 14, 'Uvoz');
    } catch (UserImportFileException $exception) {
        expect($exception->failureCode)->toBe(UserImportFailureEnum::DuplicateHeaders);
    }
});

test('payload mapper normalizes user data and tags', function () {
    $header = userImportHeaderMap([
        'Ime', 'Prezime', 'Korisničko ime', 'Email', 'JMBG',
        'Adresa', 'Mesto', 'Poštanski broj', 'Odeljenje', 'Tagovi',
    ]);

    $row = userImportPayloadMapper()->map(userImportCells([
        '  Ana  ', ' Anić ', ' ana.anic ', ' ANA.ANIC@Example.COM ', '0101990123456',
        ' Ulica 1 ', ' Beograd ', '11000', ' 5-1 ', ' lektira, Domaća književnost, LEKTIRA ',
    ]), 15, $header);

    expect($row)->not->toBeNull()
        ->and($row->failureCode)->toBeNull()
        ->and($row->payload)->toMatchArray([
            'first_name' => 'Ana',
            'last_name' => 'Anić',
            'username' => 'ana.anic',
            'email' => 'ana.anic@example.com',
            'jmbg' => '0101990123456',
            'address' => 'Ulica 1',
            'city' => 'Beograd',
            'post_code' => '11000',
            'class' => '5-1',
            'tags' => ['lektira', 'Domaća književnost'],
        ]);
});

test('payload mapper accepts rows without email', function () {
    $header = userImportHeaderMap(['Ime', 'Prezime', 'Username', 'Email']);
    $row = userImportPayloadMapper()->map(userImportCells(['Ana', 'Anić', 'ana.anic', '']), 15, $header);

    expect($row)->not->toBeNull()
        ->and($row->failureCode)->toBeNull()
        ->and($row->payload['email'])->toBeNull();
});

test('payload mapper keeps leading zeros and accepts numeric identifiers as text', function () {
    $header = userImportHeaderMap(['Ime', 'Prezime', 'Username', 'Post code', 'JMBG']);

    $row = userImportPayloadMapper()->map(userImportCells([
        'Ana', 'Anić', 'ana.anic', 11000, 1019901234567,
    ]), 15, $header);

    expect($row->payload['post_code'])->toBe('11000')
        ->and($row->payload['jmbg'])->toBe('1019901234567');
});

test('payload mapper reports missing required identity names', function (array $values, UserImportFailureEnum $failure, string $field) {
    $header = userImportHeaderMap(['Ime', 'Prezime', 'Username', 'Email']);
    $row = userImportPayloadMapper()->map(userImportCells($values), 15, $header);

    expect($row)->not->toBeNull()
        ->and($row->failureCode)->toBe($failure)
        ->and($row->failureField)->toBe($field);
})->with([
    'missing first name' => [['', 'Anić', 'ana.anic', 'ana@example.com'], UserImportFailureEnum::MissingFirstName, 'first_name'],
    'missing last name' => [['Ana', '', 'ana.anic', 'ana@example.com'], UserImportFailureEnum::MissingLastName, 'last_name'],
    'missing username' => [['Ana', 'Anić', '', 'ana@example.com'], UserImportFailureEnum::MissingUsername, 'username'],
]);

test('payload mapper rejects invalid identity fields', function (array $values, string $field, UserImportFailureEnum $failure) {
    $header = userImportHeaderMap(['Ime', 'Prezime', 'Username', 'Email', 'JMBG']);
    $row = userImportPayloadMapper()->map(userImportCells($values), 15, $header);

    expect($row->failureCode)->toBe($failure)
        ->and($row->failureField)->toBe($field);
})->with([
    'invalid email' => [['Ana', 'Anić', 'ana.anic', 'nije-email', ''], 'email', UserImportFailureEnum::InvalidEmail],
    'invalid username' => [['Ana', 'Anić', 'ana ani', 'ana@example.com', ''], 'username', UserImportFailureEnum::InvalidUsername],
    'invalid jmbg' => [['Ana', 'Anić', 'ana.anic', 'ana@example.com', '123'], 'jmbg', UserImportFailureEnum::InvalidJmbg],
]);

test('payload mapper rejects formula cells', function () {
    $header = userImportHeaderMap(['Ime', 'Prezime', 'Username', 'Email']);
    $row = userImportPayloadMapper()->map([
        Cell::fromValue('Ana'),
        Cell::fromValue('Anić'),
        Cell::fromValue('ana.anic'),
        Cell::fromValue('=A1'),
    ], 15, $header);

    expect($row->failureCode)->toBe(UserImportFailureEnum::InvalidEmail)
        ->and($row->failureField)->toBe('email');
});

test('payload mapper skips empty rows', function () {
    $header = userImportHeaderMap(['Ime', 'Prezime', 'Username', 'Email']);

    expect(userImportPayloadMapper()->map(userImportCells(['', '', '', '']), 15, $header))->toBeNull();
});

test('credentials service generates a random password of the configured length', function () {
    $service = new UserImportCredentialsService;
    $first = $service->password();
    $second = $service->password();

    expect(strlen($first))->toBe(32)
        ->and($first)->not->toBe($second);
});

test('supplied user template has the expected header, comments and no data rows', function () {
    $path = base_path('docs/sablon-uvoza-korisnika.xlsx');
    $normalizer = new ExcelCellNormalizer;
    $reader = new ExcelImportReader($normalizer);
    $mapper = new UserImportMapper(new UserImportHeaderMapper, new UserImportRowPayloadMapper($normalizer));

    $header = $reader->header($path, $mapper, 20);

    expect($header)->not->toBeNull()
        ->and($header->rowNumber)->toBe(14)
        ->and($header->columnMap)->toHaveCount(10)
        ->and($header->columnMap['first_name'])->toBe(0)
        ->and($header->columnMap['tags'])->toBe(9);

    $count = 0;

    foreach ($reader->rows($path, $header, $mapper) as $row) {
        $count++;
    }

    expect($count)->toBe(0);

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $comments = simplexml_load_string($zip->getFromName('xl/comments/comment1.xml'));
    expect($comments)->not->toBeFalse()
        ->and(count($comments->commentList->comment))->toBe(10);

    $zip->close();
});
