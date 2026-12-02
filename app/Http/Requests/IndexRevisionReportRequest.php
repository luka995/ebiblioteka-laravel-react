<?php

namespace App\Http\Requests;

use App\DTOs\Queries\RevisionReportListQueryDTO;
use App\DTOs\Queries\SortingDTO;

class IndexRevisionReportRequest extends IndexRequest
{
    public function toQueryDTO(): RevisionReportListQueryDTO
    {
        return new RevisionReportListQueryDTO(
            new SortingDTO($this->query('sort'), $this->query('direction')),
            $this->integer('per_page', 25),
        );
    }
}
