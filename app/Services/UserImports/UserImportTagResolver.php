<?php

namespace App\Services\UserImports;

use App\Enums\UserImportFailureEnum;
use App\Exceptions\UserImportRowFailureException;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserImport;
use App\Services\DatabaseExceptionService;
use Illuminate\Database\QueryException;
use Throwable;

class UserImportTagResolver
{
    /** @var array<string, Tag> */
    private array $tags = [];

    public function __construct(private readonly DatabaseExceptionService $databaseErrors) {}

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    public function sync(UserImport $import, User $user, array $names): array
    {
        $tags = [];

        foreach ($names as $name) {
            $tag = $this->findOrCreate((int) $import->library_id, $name);

            if ($tag !== null) {
                $tags[$tag->id] = $tag;
            }
        }

        if ($tags === []) {
            return [];
        }

        try {
            $user->tags()->syncWithoutDetaching(array_keys($tags));
        } catch (Throwable) {
            throw new UserImportRowFailureException(UserImportFailureEnum::TagCreationFailed);
        }

        return array_values(array_map(
            static fn (Tag $tag): string => $tag->name,
            $tags,
        ));
    }

    public function forgetRolledBackCache(): void
    {
        $this->tags = [];
    }

    private function findOrCreate(int $libraryId, string $name): ?Tag
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ($name === '') {
            return null;
        }

        $key = $libraryId.'|'.mb_strtolower($name, 'UTF-8');

        if (isset($this->tags[$key])) {
            return $this->tags[$key];
        }

        $tag = $this->find($libraryId, $name);

        if ($tag !== null) {
            return $this->tags[$key] = $tag;
        }

        try {
            $tag = Tag::query()->create([
                'library_id' => $libraryId,
                'name' => $name,
            ]);
        } catch (QueryException $exception) {
            if (! $this->databaseErrors->isUniqueViolation($exception)) {
                throw new UserImportRowFailureException(UserImportFailureEnum::TagCreationFailed);
            }

            $tag = $this->find($libraryId, $name);

            if ($tag === null) {
                throw new UserImportRowFailureException(UserImportFailureEnum::TagCreationFailed);
            }
        } catch (Throwable) {
            throw new UserImportRowFailureException(UserImportFailureEnum::TagCreationFailed);
        }

        return $this->tags[$key] = $tag;
    }

    private function find(int $libraryId, string $name): ?Tag
    {
        return Tag::query()
            ->where('library_id', $libraryId)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name, 'UTF-8')])
            ->first();
    }
}
