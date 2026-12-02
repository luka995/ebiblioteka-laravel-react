<?php

namespace App\Services;

use App\Models\Author;
use App\Models\BarcodePrintJob;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookImport;
use App\Models\Borrow;
use App\Models\Category;
use App\Models\InventoryBook;
use App\Models\Library;
use App\Models\News;
use App\Models\Place;
use App\Models\Region;
use App\Models\Reservation;
use App\Models\RevisionReport;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserImport;
use Illuminate\Database\Eloquent\Model;

/**
 * Jedini sloj koji prevodi Laravel Policy rezultate u API oblike:
 * - `resourceCan()`      -> per-resource `can` mapa (ima instancu modela)
 * - `collectionPermissions()` -> collection-level `permissions` (class-level)
 * - `globalPermissions()` -> globalne permisije za nav (`/me`)
 */
class AuthorizationService
{
    /**
     * @param  array<int, string>  $actions
     * @return array<string, bool>
     */
    public function resourceCan(?User $actor, Model $model, array $actions): array
    {
        if (! $actor) {
            return array_fill_keys($actions, false);
        }

        return collect($actions)
            ->mapWithKeys(fn (string $action) => [$action => $actor->can($action, $model)])
            ->all();
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return array{viewAny: bool, create: bool}
     */
    public function collectionPermissions(?User $actor, string $modelClass): array
    {
        if (! $actor) {
            return ['viewAny' => false, 'create' => false];
        }

        return [
            'viewAny' => $actor->can('viewAny', $modelClass),
            'create' => $actor->can('create', $modelClass),
        ];
    }

    /**
     * Globalne permisije po sekcijama (koristi se za sidebar navigaciju).
     *
     * @return array<string, array<string, bool>>
     */
    public function globalPermissions(User $actor): array
    {
        return [
            'users' => $this->collectionPermissions($actor, User::class),
            'libraries' => $this->collectionPermissions($actor, Library::class),
            'regions' => $this->collectionPermissions($actor, Region::class),
            'places' => $this->collectionPermissions($actor, Place::class),
            'tags' => $this->collectionPermissions($actor, Tag::class),
            'categories' => $this->collectionPermissions($actor, Category::class),
            'authors' => $this->collectionPermissions($actor, Author::class),
            'books' => $this->collectionPermissions($actor, Book::class),
            'book_copies' => $this->collectionPermissions($actor, BookCopy::class),
            'book_imports' => $this->collectionPermissions($actor, BookImport::class),
            'user_imports' => $this->collectionPermissions($actor, UserImport::class),
            'inventory_books' => $this->collectionPermissions($actor, InventoryBook::class),
            'revision_reports' => $this->collectionPermissions($actor, RevisionReport::class),
            'barcode_print_jobs' => $this->collectionPermissions($actor, BarcodePrintJob::class),
            'news' => $this->collectionPermissions($actor, News::class),
            'reservations' => $this->collectionPermissions($actor, Reservation::class),
            'borrows' => $this->collectionPermissions($actor, Borrow::class),
            'school_years' => $this->collectionPermissions($actor, SchoolYear::class),
            'classes' => [
                ...$this->collectionPermissions($actor, SchoolClass::class),
                'transferStudents' => $actor->can('transferStudents', SchoolClass::class),
            ],
        ];
    }
}
