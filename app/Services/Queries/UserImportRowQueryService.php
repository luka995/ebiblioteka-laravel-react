<?php

namespace App\Services\Queries;

use App\DTOs\Queries\UserImportRowListQueryDTO;
use App\Models\UserImport;
use App\Models\UserImportRow;
use App\Queries\Concerns\AppliesTransliteratedSearch;
use App\Services\Sorting\QuerySortBuilder;
use App\Services\Sorting\SortParser;
use App\Services\Sorting\SortRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class UserImportRowQueryService
{
    use AppliesTransliteratedSearch;

    public function __construct(private readonly SortParser $sortParser) {}

    /**
     * @return Builder<UserImportRow>
     */
    public function build(UserImportRowListQueryDTO $query, UserImport $import): Builder
    {
        $builder = UserImportRow::query()
            ->with(['user', 'schoolClass'])
            ->where('user_import_id', $import->id);

        if ($query->status !== null) {
            $builder->where('status', $query->status);
        }

        if ($query->failureCode !== null) {
            $builder->where('failure_code', $query->failureCode);
        }

        $search = trim((string) $query->search);

        if ($search !== '') {
            $this->applySearch($builder, $search);
        }

        $sort = $this->sortParser->parse($query->sorting->sort, $query->sorting->direction);

        return (new QuerySortBuilder)
            ->allow([
                'row_number' => 'user_import_rows.row_number',
                'status' => 'user_import_rows.status',
                'attempts' => 'user_import_rows.attempts',
                'created_at' => 'user_import_rows.created_at',
            ])
            ->defaults(new SortRule('row_number'))
            ->apply($builder, $sort);
    }

    /**
     * @return array{matching_pending_rows: int, matching_failed_rows: int}
     */
    public function matchingCounts(Builder $builder): array
    {
        $counts = (clone $builder)->setEagerLoads([])->reorder()->selectRaw(
            'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS matching_pending_rows,
            COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS matching_failed_rows',
            ['pending', 'failed'],
        )->first();

        return [
            'matching_pending_rows' => (int) $counts->matching_pending_rows,
            'matching_failed_rows' => (int) $counts->matching_failed_rows,
        ];
    }

    /**
     * @return list<int>
     */
    public function matchingIds(
        UserImportRowListQueryDTO $query,
        UserImport $import,
        string $requiredStatus,
    ): array {
        return $this->build($query, $import)
            ->where('status', $requiredStatus)
            ->lockForUpdate()
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function applySearch(Builder $query, string $term): void
    {
        $like = '%'.$term.'%';
        $operator = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

        $query->where(function (Builder $search) use ($term, $like, $operator): void {
            $search->whereRaw('CAST(user_import_rows.row_number AS TEXT) '.$operator.' ?', [$like])
                ->orWhere('user_import_rows.username', $operator, $like)
                ->orWhere('user_import_rows.email', $operator, $like)
                ->orWhere('user_import_rows.jmbg', $operator, $like)
                ->orWhere('user_import_rows.class_name', $operator, $like)
                ->orWhere('user_import_rows.bar_code', $operator, $like)
                ->orWhereHas('user', fn (Builder $user) => $user
                    ->where('name', $operator, $like)
                    ->orWhere('bar_code', $operator, $like));

            $this->whereTransliterated($search, 'user_import_rows.first_name', $term, 'or');
            $this->whereTransliterated($search, 'user_import_rows.last_name', $term, 'or');
        });
    }
}
