<?php

namespace Database\Seeders;

use App\Enums\ClearanceRequirement;
use App\Enums\ClearanceRequirementStatus;
use App\Enums\ClearanceStage;
use App\Enums\ClearanceStatement;
use App\Enums\ClearanceStatementStatus;
use App\Enums\MarpoCertificationItem;
use App\Models\ClearanceApplication;
use Illuminate\Database\Seeder;

class ClearanceSeeder extends Seeder
{
    /**
     * A sample of clearance applications, in the three shapes the page has to
     * handle: a complete folder that has been certified, a folder still being
     * received, and one that has only just been filed.
     *
     * The names are placeholders, as in the records seeder, so no real party
     * ends up in the repository. Each application is keyed by its reference, so
     * seeding twice updates the same rows rather than adding duplicates.
     *
     * @var list<array{
     *     reference: string,
     *     transferor_name: string,
     *     transferee_name: string,
     *     instrument: ClearanceStatement,
     *     title_number: string,
     *     tax_declaration_number: string|null,
     *     survey_number: string,
     *     lot_number: string,
     *     location: string,
     *     area_hectares: float,
     *     stage: ClearanceStage,
     *     filed_on: string,
     *     certified_on: string|null,
     *     marpo_items?: list<MarpoCertificationItem>,
     *     requirements: list<array{
     *         requirement: ClearanceRequirement,
     *         status: ClearanceRequirementStatus,
     *         received_on?: string|null,
     *         issued_on?: string|null,
     *         remark: string|null,
     *         other_instrument?: string|null,
     *         statements?: list<array{
     *             statement: ClearanceStatement,
     *             status: ClearanceStatementStatus
     *         }>
     *     }>
     * }>
     */
    private const APPLICATIONS = [
        [
            'reference' => 'LTC-2026-0001',
            'transferor_name' => 'SAMPLE TRANSFEROR 01',
            'transferee_name' => 'SAMPLE TRANSFEREE 01',
            'instrument' => ClearanceStatement::DeedAbsoluteSale,
            'title_number' => 'OCT-2026-0451',
            'tax_declaration_number' => null,
            'survey_number' => 'PSD-202601',
            'lot_number' => '12',
            'location' => 'Barangay Nueva Visaya, Maco',
            'area_hectares' => 1.25,
            'stage' => ClearanceStage::Certified,
            'filed_on' => '2026-10-26',
            'certified_on' => '2026-11-10',
            'marpo_items' => [
                MarpoCertificationItem::NoTenants,
                MarpoCertificationItem::NoIllegalConversion,
                MarpoCertificationItem::NoConflictingClaims,
            ],
            'requirements' => [
                [
                    'requirement' => ClearanceRequirement::NotarizedApplication,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-10-26',
                    'remark' => 'Filed by the transferee under a special power of attorney.',
                ],
                [
                    'requirement' => ClearanceRequirement::NotarizedDeed,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-10-26',
                    'remark' => null,
                    'statements' => [
                        [
                            'statement' => ClearanceStatement::DeedAbsoluteSale,
                            'status' => ClearanceStatementStatus::Present,
                        ],
                    ],
                ],
                [
                    'requirement' => ClearanceRequirement::ElectronicTitle,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-10-28',
                    'issued_on' => '2026-10-20',
                    'remark' => 'Certified copy collected from the Registry of Deeds.',
                ],
                [
                    'requirement' => ClearanceRequirement::TaxDeclaration,
                    'status' => ClearanceRequirementStatus::NotApplicable,
                    'remark' => 'The land is covered by a certificate of title, so no tax declaration was asked for.',
                ],
                [
                    'requirement' => ClearanceRequirement::TransferorAffidavit,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-10-29',
                    'remark' => 'Four statements in one notarized affidavit, signed with the spouse.',
                ],
                [
                    'requirement' => ClearanceRequirement::TransfereeAffidavit,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-10-29',
                    'remark' => null,
                ],
                [
                    'requirement' => ClearanceRequirement::TransferorAssessorCertification,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-11-03',
                    'issued_on' => '2026-10-30',
                    'remark' => 'Issued by the Municipal Assessor\'s office.',
                    'statements' => [
                        [
                            'statement' => ClearanceStatement::TransferorMunicipalAssessorCertification,
                            'status' => ClearanceStatementStatus::Present,
                        ],
                    ],
                ],
                [
                    'requirement' => ClearanceRequirement::TransfereeAssessorCertification,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-11-03',
                    'issued_on' => '2026-10-30',
                    'remark' => 'Issued by the Municipal Assessor\'s office.',
                    'statements' => [
                        [
                            'statement' => ClearanceStatement::TransfereeMunicipalAssessorCertification,
                            'status' => ClearanceStatementStatus::Present,
                        ],
                    ],
                ],
                [
                    'requirement' => ClearanceRequirement::SecretarysCertificate,
                    'status' => ClearanceRequirementStatus::NotApplicable,
                    'remark' => 'Both parties are natural persons, so no board resolution applies.',
                ],
                [
                    'requirement' => ClearanceRequirement::SpecialPowerOfAttorney,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-10-26',
                    'remark' => null,
                ],
            ],
        ],
        [
            'reference' => 'LTC-2026-0002',
            'transferor_name' => 'SAMPLE TRANSFEROR 02',
            'transferee_name' => 'SAMPLE TRANSFEREE 02',
            'instrument' => ClearanceStatement::DeedDonation,
            'title_number' => 'TCT-2026-1188',
            'tax_declaration_number' => 'TD-2026-00456',
            'survey_number' => 'PSD-202602',
            'lot_number' => '7-A',
            'location' => 'Barangay Poblacion, Maco',
            'area_hectares' => 0.85,
            'stage' => ClearanceStage::Receiving,
            'filed_on' => '2026-11-03',
            'certified_on' => null,
            'requirements' => [
                [
                    'requirement' => ClearanceRequirement::NotarizedApplication,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-11-03',
                    'remark' => 'Signed before the transferee\'s counsel in San Jose.',
                ],
                [
                    'requirement' => ClearanceRequirement::NotarizedDeed,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-11-03',
                    'remark' => 'Settlement executed by the heirs, with the lot sold to the transferee.',
                    'other_instrument' => 'Deed of Extrajudicial Settlement with Sale',
                ],
                [
                    'requirement' => ClearanceRequirement::ElectronicTitle,
                    'status' => ClearanceRequirementStatus::Missing,
                    'remark' => 'Client to submit a fresh certified copy; the one on file is more than six months old.',
                ],
                [
                    'requirement' => ClearanceRequirement::TransferorAffidavit,
                    'status' => ClearanceRequirementStatus::Received,
                    'received_on' => '2026-11-04',
                    'remark' => 'The retention and no-pending-case statements still need the spouse\'s signature.',
                ],
                [
                    'requirement' => ClearanceRequirement::TransferorAssessorCertification,
                    'status' => ClearanceRequirementStatus::Missing,
                    'remark' => 'Client to request the transferor\'s certification from the Municipal Assessor\'s office.',
                ],
            ],
        ],
        [
            'reference' => 'LTC-2026-0003',
            'transferor_name' => 'SAMPLE TRANSFEROR 03',
            'transferee_name' => 'SAMPLE TRANSFEREE 03',
            'instrument' => ClearanceStatement::DeedExchange,
            'title_number' => 'OCT-2026-0733',
            'tax_declaration_number' => null,
            'survey_number' => 'PSD-202603',
            'lot_number' => '3',
            'location' => 'Barangay Elizalde, Maco',
            'area_hectares' => 2.5,
            'stage' => ClearanceStage::Receiving,
            'filed_on' => '2026-11-16',
            'certified_on' => null,
            'requirements' => [
                [
                    'requirement' => ClearanceRequirement::TransferorAffidavit,
                    'status' => ClearanceRequirementStatus::Missing,
                    'remark' => 'Client will bring the notarized affidavit on Friday.',
                ],
                [
                    'requirement' => ClearanceRequirement::SpecialPowerOfAttorney,
                    'status' => ClearanceRequirementStatus::NotApplicable,
                    'remark' => 'The transferor is filing in person, so no representative is involved.',
                ],
            ],
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::APPLICATIONS as $sample) {
            $application = ClearanceApplication::query()->updateOrCreate(
                ['reference' => $sample['reference']],
                [
                    'transferor_name' => $sample['transferor_name'],
                    'transferee_name' => $sample['transferee_name'],
                    'instrument' => $sample['instrument'],
                    'title_number' => $sample['title_number'],
                    'tax_declaration_number' => $sample['tax_declaration_number'],
                    'survey_number' => $sample['survey_number'],
                    'lot_number' => $sample['lot_number'],
                    'location' => $sample['location'],
                    'area_hectares' => $sample['area_hectares'],
                    'stage' => $sample['stage'],
                    'filed_on' => $sample['filed_on'],
                    'certified_on' => $sample['certified_on'],
                ],
            );

            foreach ($sample['marpo_items'] ?? [] as $item) {
                $application->marpoChecks()->updateOrCreate(['item' => $item], []);
            }

            foreach ($sample['requirements'] as $requirement) {
                $application->requirements()->updateOrCreate(
                    ['requirement' => $requirement['requirement']],
                    [
                        'status' => $requirement['status'],
                        'received_on' => $requirement['received_on'] ?? null,
                        'issued_on' => $requirement['issued_on'] ?? null,
                        'remark' => $requirement['remark'],
                        'other_instrument' => $requirement['other_instrument'] ?? null,
                    ],
                );

                foreach ($requirement['statements'] ?? [] as $statement) {
                    $application->statementChecks()->updateOrCreate(
                        ['statement' => $statement['statement']],
                        ['status' => $statement['status']],
                    );
                }
            }
        }
    }
}
