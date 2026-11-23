<?php

namespace App\Enums;

/**
 * The blocks the AO 4 s. 2021 checklist is read in, so a folder can be checked
 * one source of paper at a time.
 */
enum ClearanceRequirementGroup: string
{
    case ApplicationAndDeed = 'application_and_deed';

    case Affidavits = 'affidavits';

    case Certifications = 'certifications';

    case WhenApplicable = 'when_applicable';

    public function label(): string
    {
        return match ($this) {
            self::ApplicationAndDeed => 'Application and deed',
            self::Affidavits => 'Affidavits',
            self::Certifications => 'Certifications',
            self::WhenApplicable => 'Only when applicable',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ApplicationAndDeed => 'The request itself, the instrument to be registered, and the papers that identify the land.',
            self::Affidavits => 'Sworn statements about aggregate landholding, tenancy and pending cases.',
            self::Certifications => 'Papers issued by the assessor’s office with jurisdiction over the land.',
            self::WhenApplicable => 'Needed only for a juridical owner or a representative’s filing.',
        };
    }
}
