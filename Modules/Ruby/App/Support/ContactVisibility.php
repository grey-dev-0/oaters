<?php

namespace Modules\Ruby\App\Support;

use Modules\Ruby\App\Models\Subordinate;
use Modules\Sapphire\App\Models\User;

class ContactVisibility
{
    /**
     * Resolves the contact ids whose personnel records the given viewer may
     * see on a personnel page (FR-017/FR-018).
     *
     * Returns null when the viewer holds the page's manage permission — the
     * organization-wide tier, no query constraint. Otherwise the viewer's own
     * id plus the ids of the members of the departments the viewer manages; a
     * viewer without a linked contact (contactless accounts are structurally
     * prevented, FR-020) sees nothing.
     *
     * Both r_subordinates row shapes count for department membership and
     * management: org-chart edges (manager + member) and staff-form rows
     * (pure management row, or membership row with a null manager).
     *
     * @return int[]|null
     */
    public static function ids(User $user, string $managePermission): ?array
    {
        if ($user->can($managePermission)) {
            return null;
        }

        if (($viewer = $user->contact()->first()) === null) {
            return [];
        }

        $departmentIds = Subordinate::where('manager_id', $viewer->id)
            ->pluck('department_id')->unique();

        return Subordinate::whereIn('department_id', $departmentIds)
            ->whereNotNull('contact_id')
            ->pluck('contact_id')
            ->merge([$viewer->id])
            ->unique()->values()->all();
    }
}
