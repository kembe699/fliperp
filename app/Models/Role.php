<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Extends Spatie's Role to carry an optional company_id: NULL for the fixed
 * system roles shared across every company, set for a company's own custom
 * role. See the add_company_id_to_roles_table migration for the full
 * rationale.
 */
class Role extends SpatieRole
{
    /**
     * System roles only the platform company (Nile Hive, companies.is_platform)
     * may see or hand out: super_admin and platform_admin carry platform-wide
     * permissions, so a client company must never be able to grant them to its
     * own staff.
     */
    public const PLATFORM_ONLY = ['super_admin', 'platform_admin'];

    /** Whether a user of $companyId may see and assign this role. */
    public static function platformOnlyHiddenFor(?int $companyId): bool
    {
        if ($companyId === null) {
            return false; // platform super_admin (no company) sees every role
        }

        return ! Company::whereKey($companyId)->where('is_platform', true)->exists();
    }

    public function isPlatformOnly(): bool
    {
        return in_array($this->name, self::PLATFORM_ONLY, true);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isSystemRole(): bool
    {
        return $this->company_id === null;
    }
}
