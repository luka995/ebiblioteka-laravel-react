<?php

use App\Http\Controllers\AuthorsController;
use App\Http\Controllers\BarcodePrintJobsController;
use App\Http\Controllers\BookCopiesController;
use App\Http\Controllers\BookCopyConfirmationsController;
use App\Http\Controllers\BookHistoryController;
use App\Http\Controllers\BookImportsController;
use App\Http\Controllers\BooksController;
use App\Http\Controllers\BorrowsController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CategoriesController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryBooksController;
use App\Http\Controllers\LibrariesController;
use App\Http\Controllers\LibraryRequestsController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PlacesController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegionsController;
use App\Http\Controllers\ReservationsController;
use App\Http\Controllers\RevisionReportsController;
use App\Http\Controllers\RolesController;
use App\Http\Controllers\SchoolClassesController;
use App\Http\Controllers\SchoolYearsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TagsController;
use App\Http\Controllers\UserImportsController;
use App\Http\Controllers\UserMembershipsController;
use App\Http\Controllers\UsersController;
use App\Http\Controllers\UserTagsController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

Route::prefix('v1')->middleware('auth')->group(function (): void {
    Route::get('/roles', [RolesController::class, 'index']);
    Route::get('/roles/assignable', [RolesController::class, 'assignable']);
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

    // Profile and settings
    Route::controller(ProfileController::class)->prefix('profile')->group(function (): void {
        Route::get('/', 'show');
        Route::put('/', 'update');
        Route::put('/password', 'updatePassword');
    });

    Route::controller(SettingsController::class)->prefix('settings')->group(function (): void {
        Route::get('/', 'index');
        Route::put('/', 'update');
        Route::get('/users', 'users');
    });

    // School years (super-admin only)
    Route::controller(SchoolYearsController::class)->prefix('system/school-years')->group(function (): void {
        Route::put('/automatic-activation', 'updateAutomaticActivation')->middleware('can:updateSettings,App\Models\SchoolYear');
        Route::post('/{schoolYear}/activate', 'activate')->middleware('can:activate,schoolYear');
        Route::put('/{schoolYear}', 'update')->middleware('can:update,schoolYear');
    });
    Route::apiResource('system/school-years', SchoolYearsController::class)
        ->only(['index', 'store', 'destroy'])
        ->names('api.v1.system.school-years')
        ->parameter('school-years', 'schoolYear')
        ->middlewareFor('index', 'can:viewAny,App\Models\SchoolYear')
        ->middlewareFor('store', 'can:create,App\Models\SchoolYear')
        ->middlewareFor('destroy', 'can:delete,schoolYear');

    // Classes in the active library (staff)
    Route::controller(SchoolClassesController::class)->prefix('classes')->group(function (): void {
        Route::get('/options', 'options')->middleware('can:viewAny,App\Models\SchoolClass');
        Route::get('/transfer/preview', 'transferPreview')->middleware('can:transferStudents,App\Models\SchoolClass');
        Route::post('/transfer', 'transferStudents')->middleware('can:transferStudents,App\Models\SchoolClass');
        Route::get('/{schoolClass}/students', 'students')->middleware('can:viewStudents,schoolClass');
        Route::get('/{schoolClass}/available-students', 'availableStudents')->middleware('can:assignStudents,schoolClass');
        Route::post('/{schoolClass}/students/assign', 'assignStudents')->middleware('can:assignStudents,schoolClass');
        Route::post('/{schoolClass}/students/unassign', 'unassignStudents')->middleware('can:unassignStudents,schoolClass');
        Route::put('/{schoolClass}', 'update')->middleware('can:update,schoolClass');
    });
    Route::apiResource('classes', SchoolClassesController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->names('api.v1.classes')
        ->parameter('classes', 'schoolClass')
        ->middlewareFor('index', 'can:viewAny,App\Models\SchoolClass')
        ->middlewareFor('store', 'can:create,App\Models\SchoolClass')
        ->middlewareFor('show', 'can:view,schoolClass')
        ->middlewareFor('destroy', 'can:delete,schoolClass');

    // Library registration requests (super-admin only)
    Route::controller(LibraryRequestsController::class)->prefix('library-requests')->group(function (): void {
        Route::post('/{libraryRequest}/approve', 'approve')->middleware('can:approve,libraryRequest');
        Route::post('/{libraryRequest}/reject', 'reject')->middleware('can:reject,libraryRequest');
    });
    Route::apiResource('library-requests', LibraryRequestsController::class)
        ->only(['index', 'show'])
        ->names('api.v1.library-requests')
        ->parameter('library-requests', 'libraryRequest')
        ->middlewareFor('index', 'can:viewAny,App\Models\LibraryRequest')
        ->middlewareFor('show', 'can:view,libraryRequest');

    // Catalog, reservations, and loans
    Route::get('/catalog/books/{book}', [CatalogController::class, 'book']);

    Route::controller(ReservationsController::class)->prefix('reservations')->group(function (): void {
        Route::get('/library', 'library')->middleware('can:viewAny,App\Models\Reservation');
        Route::post('/{reservation}/issue', 'issue')->middleware('can:issue,reservation');
    });
    Route::apiResource('reservations', ReservationsController::class)
        ->only(['index', 'store', 'destroy'])
        ->names('api.v1.reservations')
        ->parameter('reservations', 'reservation')
        ->middlewareFor('destroy', 'can:cancel,reservation');

    Route::controller(BorrowsController::class)->prefix('borrows')->group(function (): void {
        Route::get('/library', 'library')->middleware('can:viewAny,App\Models\Borrow');
        Route::get('/filter-options', 'filterOptions')->middleware('can:viewAny,App\Models\Borrow');
        Route::get('/lookup', 'lookup')->middleware('can:create,App\Models\Borrow');
        Route::post('/{borrow}/return', 'returnBook')->middleware('can:returnBook,borrow');
    });
    Route::apiResource('borrows', BorrowsController::class)
        ->only(['index', 'store'])
        ->names('api.v1.borrows')
        ->parameter('borrows', 'borrow')
        ->middlewareFor('store', 'can:create,App\Models\Borrow');

    // Users
    Route::prefix('users')->group(function (): void {
        Route::post('/memberships/deactivate', [UserMembershipsController::class, 'bulkDeactivate'])->middleware('can:bulkManageMemberships,App\Models\User');
        Route::post('/memberships/activate', [UserMembershipsController::class, 'bulkActivate'])->middleware('can:bulkManageMemberships,App\Models\User');
        Route::delete('/memberships', [UserMembershipsController::class, 'bulkRemove'])->middleware('can:bulkRemoveMemberships,App\Models\User');

        Route::post('/bulk/deactivate', [UsersController::class, 'bulkDestroy'])->middleware('can:bulkDelete,App\Models\User');
        Route::delete('/bulk/force', [UsersController::class, 'bulkForceDestroy'])->middleware('can:bulkForceDelete,App\Models\User');
        Route::post('/bulk/barcode', [UsersController::class, 'bulkRegenerateBarcode'])->middleware('can:bulkRegenerateBarcode,App\Models\User');
        Route::post('/bulk/barcode/print', [UsersController::class, 'bulkPrintBarcode'])->middleware('can:bulkPrintBarcode,App\Models\User');

        Route::post('/tags/assign', [UserTagsController::class, 'assign'])->middleware('can:viewAny,App\Models\User');
        Route::post('/tags/remove', [UserTagsController::class, 'remove'])->middleware('can:viewAny,App\Models\User');

        Route::get('/{user}/barcode', [UsersController::class, 'barcode'])->middleware('can:view,user');
        Route::get('/{user}/barcode/print', [UsersController::class, 'printBarcode'])->middleware('can:view,user');
        Route::get('/{user}/borrows', [BorrowsController::class, 'forUser'])->middleware('can:view,user');
        Route::put('/{user}/password', [UsersController::class, 'updatePassword'])->middleware('can:update,user');
        Route::delete('/{user}/force', [UsersController::class, 'forceDestroy'])->middleware('can:forceDelete,user');

        Route::post('/{user}/libraries/deactivate', [UserMembershipsController::class, 'deactivate'])->middleware('can:manageMemberships,user');
        Route::post('/{user}/libraries/activate', [UserMembershipsController::class, 'activate'])->middleware('can:manageMemberships,user');
        Route::delete('/{user}/libraries', [UserMembershipsController::class, 'destroy'])->middleware('can:removeMemberships,user');
        Route::put('/{user}/tags', [UserTagsController::class, 'sync'])->middleware('can:update,user');
        Route::put('/{user}', [UsersController::class, 'update'])->middleware('can:update,user');
    });
    Route::apiResource('users', UsersController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->names('api.v1.users')
        ->parameter('users', 'user')
        ->middlewareFor('index', 'can:viewAny,App\Models\User')
        ->middlewareFor('store', 'can:create,App\Models\User')
        ->middlewareFor('show', 'can:view,user')
        ->middlewareFor('destroy', 'can:delete,user');

    // Libraries and reference data
    Route::controller(LibrariesController::class)->prefix('libraries')->group(function (): void {
        Route::get('/{library}/settings', 'settings')->middleware('can:view,library');
        Route::put('/{library}/settings', 'updateSettings')->middleware('can:updateSettings,library');
        Route::post('/{library}/restore', 'restore')->middleware('can:restore,library');
        Route::put('/{library}', 'update')->middleware('can:update,library');
    });
    Route::apiResource('libraries', LibrariesController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->names('api.v1.libraries')
        ->parameter('libraries', 'library')
        ->middlewareFor('index', 'can:viewAny,App\Models\Library')
        ->middlewareFor('store', 'can:create,App\Models\Library')
        ->middlewareFor('show', 'can:view,library')
        ->middlewareFor('destroy', 'can:delete,library');

    Route::controller(RegionsController::class)->prefix('regions')->group(function (): void {
        Route::put('/{region}', 'update')->middleware('can:update,region');
    });
    Route::apiResource('regions', RegionsController::class)
        ->only(['index', 'store', 'destroy'])
        ->names('api.v1.regions')
        ->parameter('regions', 'region')
        ->middlewareFor('index', 'can:viewAny,App\Models\Region')
        ->middlewareFor('store', 'can:create,App\Models\Region')
        ->middlewareFor('destroy', 'can:delete,region');

    Route::controller(PlacesController::class)->prefix('places')->group(function (): void {
        Route::put('/{place}', 'update')->middleware('can:update,place');
    });
    Route::apiResource('places', PlacesController::class)
        ->only(['index', 'store', 'destroy'])
        ->names('api.v1.places')
        ->parameter('places', 'place')
        ->middlewareFor('index', 'can:viewAny,App\Models\Place')
        ->middlewareFor('store', 'can:create,App\Models\Place')
        ->middlewareFor('destroy', 'can:delete,place');

    Route::controller(TagsController::class)->prefix('tags')->group(function (): void {
        Route::put('/{tag}', 'update')->middleware('can:update,tag');
    });
    Route::apiResource('tags', TagsController::class)
        ->only(['index', 'store', 'destroy'])
        ->names('api.v1.tags')
        ->parameter('tags', 'tag')
        ->middlewareFor('index', 'can:viewAny,App\Models\Tag')
        ->middlewareFor('store', 'can:create,App\Models\Tag')
        ->middlewareFor('destroy', 'can:delete,tag');

    Route::controller(CategoriesController::class)->prefix('categories')->group(function (): void {
        Route::put('/{category}', 'update')->middleware('can:update,category');
    });
    Route::apiResource('categories', CategoriesController::class)
        ->only(['index', 'store', 'destroy'])
        ->names('api.v1.categories')
        ->parameter('categories', 'category')
        ->middlewareFor('index', 'can:viewAny,App\Models\Category')
        ->middlewareFor('store', 'can:create,App\Models\Category')
        ->middlewareFor('destroy', 'can:delete,category');

    Route::controller(AuthorsController::class)->prefix('authors')->group(function (): void {
        Route::put('/{author}', 'update')->middleware('can:update,author');
    });
    Route::apiResource('authors', AuthorsController::class)
        ->only(['index', 'store', 'destroy'])
        ->names('api.v1.authors')
        ->parameter('authors', 'author')
        ->middlewareFor('index', 'can:viewAny,App\Models\Author')
        ->middlewareFor('store', 'can:create,App\Models\Author')
        ->middlewareFor('destroy', 'can:delete,author');

    // Books and copies
    Route::controller(BooksController::class)->prefix('books')->group(function (): void {
        Route::get('/isbn-lookup', 'isbnLookup')->middleware('can:viewAny,App\Models\Book');
        Route::get('/duplicate-check', 'duplicateCheck')->middleware('can:viewAny,App\Models\Book');
        Route::get('/archive', 'archive')->middleware('can:viewAny,App\Models\Book');
        Route::post('/upload-cover', 'uploadCover')->middleware('can:create,App\Models\Book');
        Route::post('/{book}/restore', 'restore')->middleware('can:restore,book')->withTrashed();
        Route::delete('/{book}/force', 'forceDestroy')->middleware('can:forceDelete,book')->withTrashed();
        Route::put('/{book}', 'update')->middleware('can:update,book');
    });
    Route::controller(BookCopiesController::class)->prefix('books/{book}')->group(function (): void {
        Route::post('/copies', 'store')->middleware('can:update,book');
    });
    Route::apiResource('books', BooksController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->names('api.v1.books')
        ->parameter('books', 'book')
        ->middlewareFor('index', 'can:viewAny,App\Models\Book')
        ->middlewareFor('store', 'can:create,App\Models\Book')
        ->middlewareFor('show', 'can:view,book')
        ->middlewareFor('destroy', 'can:delete,book');

    Route::controller(BookCopiesController::class)->prefix('book-copies')->group(function (): void {
        Route::post('/bulk/print', 'bulkPrint')->middleware('can:viewAny,App\Models\BookCopy');
        Route::post('/inventory-sequence/sync', 'syncInventorySequence')->middleware('can:syncInventory,App\Models\BookCopy');
        Route::get('/lookup', 'lookup')->middleware('can:viewAny,App\Models\BookCopy');
        Route::get('/archive', 'archive')->middleware('can:viewAny,App\Models\BookCopy');
        Route::get('/{bookCopy}/history', [BookHistoryController::class, 'forCopy'])->middleware('can:view,bookCopy');
        Route::post('/{bookCopy}/restore', 'restore')->middleware('can:restore,bookCopy')->withTrashed();
        Route::delete('/{bookCopy}/force', 'forceDestroy')->middleware('can:forceDelete,bookCopy')->withTrashed();
        Route::post('/{bookCopy}/write-off', 'writeOff')->middleware('can:writeOff,bookCopy');
        Route::patch('/{bookCopy}/write-off', 'updateWriteOff')->middleware('can:writeOff,bookCopy');
        Route::post('/{bookCopy}/write-off/cancel', 'cancelWriteOff')->middleware('can:writeOff,bookCopy');
        Route::put('/{bookCopy}/rec-error', 'recError')->middleware('can:update,bookCopy');
        Route::put('/{bookCopy}', 'update')->middleware('can:update,bookCopy');
    });
    Route::controller(BookCopyConfirmationsController::class)->prefix('book-copies/{bookCopy}/confirmations')->group(function (): void {
        Route::get('/', 'index')->middleware('can:view,bookCopy');
        Route::post('/', 'store')->middleware('can:confirm,bookCopy');
        Route::delete('/{confirmation}', 'destroy')->middleware('can:deleteConfirmation,bookCopy');
    });
    Route::apiResource('book-copies', BookCopiesController::class)
        ->only(['index', 'show', 'destroy'])
        ->names('api.v1.book-copies')
        ->parameter('book-copies', 'bookCopy')
        ->middlewareFor('index', 'can:viewAny,App\Models\BookCopy')
        ->middlewareFor('show', 'can:view,bookCopy')
        ->middlewareFor('destroy', 'can:delete,bookCopy');

    // Barcode printing and inventory books
    Route::controller(BarcodePrintJobsController::class)->prefix('barcode-print-jobs')->group(function (): void {
        Route::get('/{barcodePrintJob}/download', 'download')->middleware('can:download,barcodePrintJob');
    });
    Route::apiResource('barcode-print-jobs', BarcodePrintJobsController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->names('api.v1.barcode-print-jobs')
        ->parameter('barcode-print-jobs', 'barcodePrintJob')
        ->middlewareFor('index', 'can:viewAny,App\Models\BarcodePrintJob')
        ->middlewareFor('store', 'can:create,App\Models\BarcodePrintJob')
        ->middlewareFor('show', 'can:view,barcodePrintJob')
        ->middlewareFor('destroy', 'can:delete,barcodePrintJob');

    Route::controller(InventoryBooksController::class)->prefix('inventory-books')->group(function (): void {
        Route::get('/{inventoryBook}/download', 'download')->middleware('can:download,inventoryBook');
    });
    Route::apiResource('inventory-books', InventoryBooksController::class)
        ->only(['index', 'store', 'show'])
        ->names('api.v1.inventory-books')
        ->parameter('inventory-books', 'inventoryBook')
        ->middlewareFor('index', 'can:viewAny,App\Models\InventoryBook')
        ->middlewareFor('store', 'can:create,App\Models\InventoryBook')
        ->middlewareFor('show', 'can:view,inventoryBook');

    Route::controller(RevisionReportsController::class)->prefix('revision-reports')->group(function (): void {
        Route::get('/{revisionReport}/download', 'download')->middleware('can:download,revisionReport');
        Route::delete('/{revisionReport}', 'destroy')->middleware('can:delete,revisionReport');
    });
    Route::apiResource('revision-reports', RevisionReportsController::class)
        ->only(['index', 'store'])
        ->names('api.v1.revision-reports')
        ->parameter('revision-reports', 'revisionReport')
        ->middlewareFor('index', 'can:viewAny,App\Models\RevisionReport')
        ->middlewareFor('store', 'can:create,App\Models\RevisionReport');

    // Imports
    Route::controller(BookImportsController::class)->prefix('book-imports')->group(function (): void {
        Route::get('/{bookImport}/rows', 'rows')->middleware('can:view,bookImport');
        Route::post('/{bookImport}/start', 'start')->middleware('can:start,bookImport');
        Route::post('/{bookImport}/cancel', 'cancel')->middleware('can:cancel,bookImport');
        Route::patch('/{bookImport}/rows/{row}', 'updateRow')->middleware('can:updateRow,bookImport');
        Route::post('/{bookImport}/retry', 'retry')->middleware('can:retry,bookImport');
        Route::post('/{bookImport}/retry-preparation', 'retryPreparation')->middleware('can:retryPreparation,bookImport');
    });
    Route::apiResource('book-imports', BookImportsController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->names('api.v1.book-imports')
        ->parameter('book-imports', 'bookImport')
        ->middlewareFor('index', 'can:viewAny,App\Models\BookImport')
        ->middlewareFor('store', 'can:create,App\Models\BookImport')
        ->middlewareFor('show', 'can:view,bookImport')
        ->middlewareFor('destroy', 'can:delete,bookImport');

    Route::controller(UserImportsController::class)->prefix('user-imports')->group(function (): void {
        Route::get('/{userImport}/rows', 'rows')->middleware('can:view,userImport');
        Route::post('/{userImport}/start', 'start')->middleware('can:start,userImport');
        Route::post('/{userImport}/cancel', 'cancel')->middleware('can:cancel,userImport');
        Route::patch('/{userImport}/rows/{row}', 'updateRow')->middleware('can:updateRow,userImport');
        Route::post('/{userImport}/retry', 'retry')->middleware('can:retry,userImport');
        Route::post('/{userImport}/retry-preparation', 'retryPreparation')->middleware('can:retryPreparation,userImport');
    });
    Route::apiResource('user-imports', UserImportsController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->names('api.v1.user-imports')
        ->parameter('user-imports', 'userImport')
        ->middlewareFor('index', 'can:viewAny,App\Models\UserImport')
        ->middlewareFor('store', 'can:create,App\Models\UserImport')
        ->middlewareFor('show', 'can:view,userImport')
        ->middlewareFor('destroy', 'can:delete,userImport');

    // News
    Route::controller(NewsController::class)->prefix('news')->group(function (): void {
        Route::post('/upload-image', 'uploadImage')->middleware('can:create,App\Models\News');
        Route::put('/{news}', 'update')->middleware('can:update,news');
    });
    Route::apiResource('news', NewsController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->names('api.v1.news')
        ->parameter('news', 'news')
        ->middlewareFor('index', 'can:viewAny,App\Models\News')
        ->middlewareFor('store', 'can:create,App\Models\News')
        ->middlewareFor('show', 'can:view,news')
        ->middlewareFor('destroy', 'can:delete,news');
});
