<?php

namespace App\Enums;

/**
 * The papers DAR A.O. No. 04, s. 2021 asks the client to submit before a land
 * transfer clearance (LTC) can be processed.
 *
 * The MARPO certification (LTC Form No. 2) is not on this list: the municipal
 * office issues it, which is the second MARO step rather than a paper received
 * from the client.
 *
 * The value is what the database stores, so renaming a case would orphan the
 * check already recorded under the old name; the label, description and group
 * are free to be reworded.
 */
enum ClearanceRequirement: string
{
    case NotarizedApplication = 'notarized_application';

    case NotarizedDeed = 'notarized_deed';

    case ElectronicTitle = 'electronic_title';

    case TaxDeclaration = 'tax_declaration';

    case TransferorAffidavit = 'transferor_affidavit';

    case TransfereeAffidavit = 'transferee_affidavit';

    case TransferorAssessorCertification = 'transferor_assessor_certification';

    case TransfereeAssessorCertification = 'transferee_assessor_certification';

    case SecretarysCertificate = 'secretarys_certificate';

    case SpecialPowerOfAttorney = 'special_power_of_attorney';

    /**
     * The requirement as it is written on the checklist.
     */
    public function label(): string
    {
        return match ($this) {
            self::NotarizedApplication => 'Notarized application for land transfer clearance',
            self::NotarizedDeed => 'Notarized deed or instrument to be registered',
            self::ElectronicTitle => 'Electronic copy of the certificate of title (OCT/TCT)',
            self::TaxDeclaration => 'Tax declaration',
            self::TransferorAffidavit => 'Transferor’s affidavit',
            self::TransfereeAffidavit => 'Transferee’s affidavit of aggregate landholding',
            self::TransferorAssessorCertification => 'Transferor’s assessor certification of aggregate landholding',
            self::TransfereeAssessorCertification => 'Transferee’s assessor certification of aggregate landholding',
            self::SecretarysCertificate => 'Secretary’s certificate or board resolution',
            self::SpecialPowerOfAttorney => 'Special power of attorney',
        };
    }

    /**
     * What the paper has to say, for the one line under its label.
     */
    public function description(): string
    {
        return match ($this) {
            self::NotarizedApplication => 'LTC Form No. 1, signed by the transferor or an authorised representative and notarized.',
            self::NotarizedDeed => 'The instrument that transfers the land. Check each one presented, or type the one not in the list.',
            self::ElectronicTitle => 'Certified copy of the OCT/TCT, issued within the last six months.',
            self::TaxDeclaration => 'Only when the land is not yet covered by a certificate of title.',
            self::TransferorAffidavit => 'Four sworn statements, filed as one notarized affidavit.',
            self::TransfereeAffidavit => 'One sworn statement, signed with the spouse.',
            self::TransferorAssessorCertification => 'One set for the transferor, from the Municipal, City or Provincial Assessor, issued within the last six months.',
            self::TransfereeAssessorCertification => 'One set for the transferee, from the Municipal, City or Provincial Assessor, issued within the last six months.',
            self::SecretarysCertificate => 'Only when the transferor or transferee is a corporation or other juridical person.',
            self::SpecialPowerOfAttorney => 'Only when a representative files and signs on the transferor’s behalf.',
        };
    }

    /**
     * The lines checked one by one inside the paper.
     *
     * A.O. No. 04, s. 2021 bundles four statements into the transferor’s
     * affidavit, while the transferee swears only to aggregate landholding.
     * The assessor certification lists the three offices that may issue it, so
     * the one that did can be marked. Papers with no sub-list return none.
     *
     * @return list<ClearanceStatement>
     */
    public function statements(): array
    {
        return array_values(array_filter(
            ClearanceStatement::cases(),
            fn (ClearanceStatement $statement): bool => $statement->requirement() === $this,
        ));
    }

    /**
     * The block of the checklist the paper belongs to.
     */
    public function group(): ClearanceRequirementGroup
    {
        return match ($this) {
            self::NotarizedApplication,
            self::NotarizedDeed,
            self::ElectronicTitle,
            self::TaxDeclaration => ClearanceRequirementGroup::ApplicationAndDeed,
            self::TransferorAffidavit,
            self::TransfereeAffidavit => ClearanceRequirementGroup::Affidavits,
            self::TransferorAssessorCertification,
            self::TransfereeAssessorCertification => ClearanceRequirementGroup::Certifications,
            self::SecretarysCertificate,
            self::SpecialPowerOfAttorney => ClearanceRequirementGroup::WhenApplicable,
        };
    }

    /**
     * Whether the paper is only needed in some cases, so it can be marked as
     * not applicable rather than left outstanding forever.
     */
    public function isConditional(): bool
    {
        return in_array($this, [
            self::TaxDeclaration,
            self::TransferorAssessorCertification,
            self::TransfereeAssessorCertification,
            self::SecretarysCertificate,
            self::SpecialPowerOfAttorney,
        ], true);
    }

    /**
     * Whether the paper goes stale, so its issue date is tracked and flagged
     * once the six-month rule is broken.
     */
    public function expiresAfterSixMonths(): bool
    {
        return in_array($this, [
            self::ElectronicTitle,
            self::TransferorAssessorCertification,
            self::TransfereeAssessorCertification,
        ], true);
    }
}
