<?php

namespace App\Services\Queries;

use App\DTOs\Queries\UserImportListQueryDTO;
use App\Models\Library;
use App\Models\UserImport;
use App\Services\Sorting\QuerySortBuilder;
use App\Services\Sorting\SortParser;
use App\Services\Sorting\SortRule;
use Illuminate\Database\Eloquent\Builder;

final class UserImportQueryService
{
    public function __construct(private readonly SortParser $sortParser) {}

    /**
     * @return Builder<UserImport>
     */
    public function build(UserImportListQueryDTO $query, Library $library): Builder
    {
        $builder = UserImport::query()
            ->with(['library', 'user', 'schoolYear'])
            ->where('library_id', $library->id);
        $sort = $this->sortParser->parse($query->sorting->sort, $query->sorting->direction);

        return (new QuerySortBuilder)
            ->allow([
                'created_at' => 'user_imports.created_at',
                'status' => 'user_imports.status',
                'total_rows' => 'user_imports.total_rows',
                'imported_rows' => 'user_imports.imported_rows',
                'failed_rows' => 'user_imports.failed_rows',
                'requested_by' => fn (Builder $query, string $direction) => $query->orderByRaw(
                    '(select name from users where users.id = user_imports.user_id) '.$direction
                ),
            ])
            ->defaults(new SortRule('created_at', 'desc'))
            ->apply($builder, $sort);
    }
}
