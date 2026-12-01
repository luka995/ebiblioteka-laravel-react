<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserImport;

class UserImportPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isLibraryAdmin();
    }

    public function create(User $actor): bool
    {
        return $actor->isLibraryAdmin();
    }

    public function view(User $actor, UserImport $import): bool
    {
        return $this->inScope($actor, $import);
    }

    public function start(User $actor, UserImport $import): bool
    {
        return $this->inScope($actor, $import);
    }

    public function retry(User $actor, UserImport $import): bool
    {
        return $this->inScope($actor, $import);
    }

    public function retryPreparation(User $actor, UserImport $import): bool
    {
        return $this->inScope($actor, $import) && ! $import->hasImportedOutput();
    }

    public function updateRow(User $actor, UserImport $import): bool
    {
        return $this->inScope($actor, $import);
    }

    public function cancel(User $actor, UserImport $import): bool
    {
        return $this->inScope($actor, $import);
    }

    public function delete(User $actor, UserImport $import): bool
    {
        return $this->inScope($actor, $import);
    }

    private function inScope(User $actor, UserImport $import): bool
    {
        return $actor->isLibraryAdmin($import->library_id);
    }
}
