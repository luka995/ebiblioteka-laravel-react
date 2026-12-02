<?php

namespace App\Services\Queries;

use App\DTOs\Queries\RevisionReportListQueryDTO;
use App\Models\Library;
use App\Models\RevisionReport;
use App\Services\Sorting\QuerySortBuilder;
use App\Services\Sorting\SortParser;
use App\Services\Sorting\SortRule;
use Illuminate\Database\Eloquent\Builder;

final class RevisionReportListQueryService
{
    public function __construct(private readonly SortParser $sortParser) {}

    /**
     * @return Builder<RevisionReport>
     */
    public function build(RevisionReportListQueryDTO $query, Library $library): Builder
    {
        $builder = RevisionReport::query()
            ->with(['library', 'user'])
            ->where('library_id', $library->id);

        $sort = $this->sortParser->parse($query->sorting->sort, $query->sorting->direction);

        return (new QuerySortBuilder)
            ->allow([
                'created_at' => 'revision_reports.created_at',
                'status' => 'revision_reports.status',
                'from_date' => 'revision_reports.from_date',
                'to_date' => 'revision_reports.to_date',
                'requested_by' => fn (Builder $query, string $direction) => $query->orderByRaw(
                    '(select name from users where users.id = revision_reports.user_id) '.$direction
                ),
            ])
            ->defaults(new SortRule('created_at', 'desc'))
            ->apply($builder, $sort);
    }
}
