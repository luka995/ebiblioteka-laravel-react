<?php

namespace App\Policies;

use App\Models\RevisionReport;
use App\Models\User;

class RevisionReportPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isStaff();
    }

    public function create(User $actor): bool
    {
        return $actor->isStaff();
    }

    public function view(User $actor, RevisionReport $report): bool
    {
        return $this->inScope($actor, $report);
    }

    public function download(User $actor, RevisionReport $report): bool
    {
        return $this->inScope($actor, $report);
    }

    public function delete(User $actor, RevisionReport $report): bool
    {
        return $actor->isSuperAdmin() || $actor->isLibraryAdminIn($report->library_id);
    }

    private function inScope(User $actor, RevisionReport $report): bool
    {
        return $actor->isSuperAdmin() || $actor->isStaffIn($report->library_id);
    }
}
