<?php

namespace App\Services\UserImports;

use App\Enums\SchoolGrade;
use App\Enums\UserImportFailureEnum;
use App\Exceptions\UserImportRowFailureException;
use App\Models\SchoolClass;
use App\Models\User;
use App\Models\UserImport;
use App\Services\DatabaseExceptionService;
use App\Services\SchoolClassService;
use Illuminate\Database\QueryException;
use Throwable;

class UserImportClassResolver
{
    /** @var array<string, SchoolClass> */
    private array $classes = [];

    public function __construct(
        private readonly SchoolClassService $schoolClasses,
        private readonly DatabaseExceptionService $databaseErrors,
    ) {}

    public function findOrCreate(UserImport $import, ?string $className): ?SchoolClass
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $className));

        if ($name === '') {
            return null;
        }

        if ($import->school_year_id === null) {
            throw new UserImportRowFailureException(UserImportFailureEnum::MissingSchoolYear);
        }

        $key = mb_strtolower($name, 'UTF-8');

        if (isset($this->classes[$key])) {
            return $this->classes[$key];
        }

        $class = $this->find($import, $name);

        if ($class !== null) {
            return $this->classes[$key] = $this->ensureActive($class);
        }

        $grade = $this->gradeFromName($name);

        if ($grade === null) {
            throw new UserImportRowFailureException(UserImportFailureEnum::InvalidClassGrade);
        }

        try {
            $class = SchoolClass::query()->create([
                'library_id' => $import->library_id,
                'school_year_id' => $import->school_year_id,
                'grade' => $grade->value,
                'name' => $name,
                'teacher_name' => null,
                'is_active' => true,
            ]);
        } catch (QueryException $exception) {
            if (! $this->databaseErrors->isUniqueViolation($exception)) {
                throw new UserImportRowFailureException(UserImportFailureEnum::ClassCreationFailed);
            }

            $class = $this->find($import, $name);

            if ($class === null) {
                throw new UserImportRowFailureException(UserImportFailureEnum::ClassCreationFailed);
            }

            $class = $this->ensureActive($class);
        } catch (Throwable) {
            throw new UserImportRowFailureException(UserImportFailureEnum::ClassCreationFailed);
        }

        return $this->classes[$key] = $class;
    }

    public function assign(UserImport $import, User $user, ?SchoolClass $class): void
    {
        if ($class === null) {
            return;
        }

        $actor = $import->user;

        if ($actor === null) {
            throw new UserImportRowFailureException(UserImportFailureEnum::MissingActor);
        }

        try {
            $this->schoolClasses->assignStudents($class, [$user->id], $actor, false);
        } catch (Throwable) {
            throw new UserImportRowFailureException(UserImportFailureEnum::ClassEnrollmentFailed);
        }
    }

    public function gradeFromName(string $name): ?SchoolGrade
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if (preg_match('~^\s*(VIII|VII|VI|V|IV|III|II|I)\s*$~iu', $name, $matches)) {
            return $this->romanGrade($matches[1]);
        }

        if (preg_match('~^\s*(VIII|VII|VI|V|IV|III|II|I)\s*[-/.]?\s*\d~iu', $name, $matches)) {
            return $this->romanGrade($matches[1]);
        }

        if (preg_match('~^\s*(VIII|VII|VI|V|IV|III|II|I)(?:\s*[-/.]\s*|\s+)[A-Za-zČĆŽŠĐ]~iu', $name, $matches)) {
            return $this->romanGrade($matches[1]);
        }

        if (preg_match('~^\s*([1-8])(?!\d)(?=\s|[-/.]|[A-Za-zČĆŽŠĐ]|$)~u', $name, $matches)) {
            return SchoolGrade::from((int) $matches[1]);
        }

        return null;
    }

    public function forgetRolledBackCache(): void
    {
        $this->classes = [];
    }

    private function find(UserImport $import, string $name): ?SchoolClass
    {
        return SchoolClass::query()
            ->where('library_id', $import->library_id)
            ->where('school_year_id', $import->school_year_id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name, 'UTF-8')])
            ->first();
    }

    private function ensureActive(SchoolClass $class): SchoolClass
    {
        if (! $class->is_active) {
            throw new UserImportRowFailureException(UserImportFailureEnum::ClassInactive);
        }

        return $class;
    }

    private function romanGrade(string $roman): SchoolGrade
    {
        return SchoolGrade::from(match (mb_strtoupper($roman, 'UTF-8')) {
            'I' => 1,
            'II' => 2,
            'III' => 3,
            'IV' => 4,
            'V' => 5,
            'VI' => 6,
            'VII' => 7,
            'VIII' => 8,
        });
    }
}
