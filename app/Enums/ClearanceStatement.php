<?php

namespace App\Enums;

/**
 * The lines checked one by one inside a paper.
 *
 * A.O. No. 04, s. 2021 bundles four statements into the transferor’s
 * affidavit, while the transferee swears only to aggregate landholding. The
 * deed may be any of several instruments, so each one the client presents is
 * ticked, and one that is not listed is typed into the deed’s own field. The
 * assessor certification is issued by one of three offices, so each party’s
 * certification lists all three and the one that issued is marked.
 *
 * The value is what the database stores, so renaming a case would orphan the
 * mark already recorded under the old name; the label is free to be reworded.
 */
enum ClearanceStatement: string
{
    case TransferorAggregateLandholding = 'transferor_aggregate_landholding';

    case TransferorRetention = 'transferor_retention';

    case TransferorPreemptionRedemption = 'transferor_preemption_redemption';

    case TransferorNoPendingCase = 'transferor_no_pending_case';

    case TransfereeAggregateLandholding = 'transferee_aggregate_landholding';

    case DeedExtrajudicialSettlement = 'deed_extrajudicial_settlement';

    case DeedSelfAdjudication = 'deed_self_adjudication';

    case DeedAbsoluteSale = 'deed_absolute_sale';

    case DeedDonation = 'deed_donation';

    case DeedConditionalSale = 'deed_conditional_sale';

    case DeedExchange = 'deed_exchange';

    case DeedAssignment = 'deed_assignment';

    case DeedPartition = 'deed_partition';

    case DeedQuitclaim = 'deed_quitclaim';

    case TransferorMunicipalAssessorCertification = 'transferor_municipal_assessor_certification';

    case TransferorCityAssessorCertification = 'transferor_city_assessor_certification';

    case TransferorProvincialAssessorCertification = 'transferor_provincial_assessor_certification';

    case TransfereeMunicipalAssessorCertification = 'transferee_municipal_assessor_certification';

    case TransfereeCityAssessorCertification = 'transferee_city_assessor_certification';

    case TransfereeProvincialAssessorCertification = 'transferee_provincial_assessor_certification';

    /**
     * The line as it is written on the checklist.
     */
    public function label(): string
    {
        return match ($this) {
            self::TransferorAggregateLandholding,
            self::TransfereeAggregateLandholding => 'Affidavit of Aggregate Landholding',
            self::TransferorRetention => 'Affidavit of Retention',
            self::TransferorPreemptionRedemption => 'Non-tenancy or tenancy with compliance with the tenant’s right of pre-emption and/or redemption',
            self::TransferorNoPendingCase => 'No pending case before the regular courts or any other tribunal involving the land subject of the transaction, or the case has been decided with finality',
            self::DeedExtrajudicialSettlement => 'Deed of Extrajudicial Settlement of Estate',
            self::DeedSelfAdjudication => 'Deed of Self-Adjudication',
            self::DeedAbsoluteSale => 'Deed of Absolute Sale',
            self::DeedDonation => 'Deed of Donation',
            self::DeedConditionalSale => 'Deed of Conditional Sale',
            self::DeedExchange => 'Deed of Exchange',
            self::DeedAssignment => 'Deed of Assignment',
            self::DeedPartition => 'Deed of Partition',
            self::DeedQuitclaim => 'Deed of Quitclaim or Waiver of Rights',
            self::TransferorMunicipalAssessorCertification,
            self::TransfereeMunicipalAssessorCertification => 'Municipal Assessor Certification',
            self::TransferorCityAssessorCertification,
            self::TransfereeCityAssessorCertification => 'City Assessor Certification',
            self::TransferorProvincialAssessorCertification,
            self::TransfereeProvincialAssessorCertification => 'Provincial Assessor Certification',
        };
    }

    /**
     * The paper the line belongs to.
     */
    public function requirement(): ClearanceRequirement
    {
        return match ($this) {
            self::TransferorAggregateLandholding,
            self::TransferorRetention,
            self::TransferorPreemptionRedemption,
            self::TransferorNoPendingCase => ClearanceRequirement::TransferorAffidavit,
            self::TransfereeAggregateLandholding => ClearanceRequirement::TransfereeAffidavit,
            self::DeedExtrajudicialSettlement,
            self::DeedSelfAdjudication,
            self::DeedAbsoluteSale,
            self::DeedDonation,
            self::DeedConditionalSale,
            self::DeedExchange,
            self::DeedAssignment,
            self::DeedPartition,
            self::DeedQuitclaim => ClearanceRequirement::NotarizedDeed,
            self::TransferorMunicipalAssessorCertification,
            self::TransferorCityAssessorCertification,
            self::TransferorProvincialAssessorCertification => ClearanceRequirement::TransferorAssessorCertification,
            self::TransfereeMunicipalAssessorCertification,
            self::TransfereeCityAssessorCertification,
            self::TransfereeProvincialAssessorCertification => ClearanceRequirement::TransfereeAssessorCertification,
        };
    }

    /**
     * Whether the line is one of the instruments the deed may have been, so
     * the checklist shows a plain tick rather than a present/missing pair.
     */
    public function isInstrument(): bool
    {
        return $this->requirement() === ClearanceRequirement::NotarizedDeed;
    }

    /**
     * Every instrument the deed may have been, in the order the checklist
     * lists them. This is also the vocabulary the new-application form offers
     * as "instrument being used".
     *
     * @return array<int, self>
     */
    public static function instruments(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $case): bool => $case->isInstrument(),
        ));
    }

    /**
     * Whether the instrument already says who holds the land, so the side
     * giving it up has nobody to name: an estate settled among its heirs, or
     * one heir adjudicating the whole estate to himself.
     */
    public function hasNoTransferor(): bool
    {
        return in_array($this, [self::DeedExtrajudicialSettlement, self::DeedSelfAdjudication], true);
    }

    /**
     * Whether the instrument can only ever name one person receiving the land,
     * which is the case when a single heir self-adjudicates the estate.
     */
    public function allowsOneTransfereeOnly(): bool
    {
        return $this === self::DeedSelfAdjudication;
    }
}
