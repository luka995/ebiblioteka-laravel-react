<?php

namespace App\Services\UserImports;

use App\DTOs\ExcelImportHeaderMapDTO;
use App\DTOs\UserImportRowDataDTO;
use App\Services\ExcelImports\ExcelImportMapper;

/**
 * @implements ExcelImportMapper<UserImportRowDataDTO>
 */
final class UserImportMapper implements ExcelImportMapper
{
    public function __construct(
        private readonly UserImportHeaderMapper $headers,
        private readonly UserImportRowPayloadMapper $rows,
    ) {}

    public function mapHeader(array $headers, int $rowNumber, string $sheetName): ?ExcelImportHeaderMapDTO
    {
        return $this->headers->map($headers, $rowNumber, $sheetName);
    }

    public function mapRow(array $cells, int $rowNumber, ExcelImportHeaderMapDTO $header): ?UserImportRowDataDTO
    {
        return $this->rows->map($cells, $rowNumber, $header);
    }
}
