<?php

namespace App\Enums;

/**
 * The statements ticked on LTC Form No. 2, the MARPO certification.
 *
 * The form prints four statements, and the office marks the ones its records
 * and field investigation support. The first two are direct opposites — either
 * there are agricultural tenants on the land or there are none — so only one
 * of them may stand on a single certification.
 *
 * The value is what the database stores, so renaming a case would orphan the
 * tick already recorded under the old name; the label is free to be reworded.
 */
enum MarpoCertificationItem: string
{
    case TenantsPresent = 'tenants_present';

    case NoTenants = 'no_tenants';

    case NoIllegalConversion = 'no_illegal_conversion';

    case NoConflictingClaims = 'no_conflicting_claims';

    /**
     * The statement as it is printed on the form.
     */
    public function label(): string
    {
        return match ($this) {
            self::TenantsPresent => 'There are agricultural tenants/leaseholders, farmworker, actual tillers, and other workers directly tilling on the subject land.',
            self::NoTenants => 'There are no agricultural tenants/leaseholders, actual tillers, and other workers directly tilling on the subject land.',
            self::NoIllegalConversion => 'There are no erected/ongoing construction of buildings or non-agricultural related development/activities which would warrant the filing of an illegal conversion or premature conversion case pursuant to R.A. No. 6657, as amended by R.A. No. 9700, and R.A. No. 8435, and its pertinent rules and regulations.',
            self::NoConflictingClaims => 'There are no conflict of claims involving the subject land by and between the families or third person claimant.',
        };
    }

    /**
     * The statement that cannot stand beside this one, or null when the
     * statement is independent.
     */
    public function opposite(): ?self
    {
        return match ($this) {
            self::TenantsPresent => self::NoTenants,
            self::NoTenants => self::TenantsPresent,
            self::NoIllegalConversion,
            self::NoConflictingClaims => null,
        };
    }
}
