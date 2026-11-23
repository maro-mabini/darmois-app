<?php

namespace App\Enums;

/**
 * Whether one statement inside an affidavit is present or missing.
 *
 * A statement nobody has looked at yet has no row at all, so it is neither.
 */
enum ClearanceStatementStatus: string
{
    case Present = 'present';

    case Missing = 'missing';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Present',
            self::Missing => 'Missing',
        };
    }
}
