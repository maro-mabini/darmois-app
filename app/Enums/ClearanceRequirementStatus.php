<?php

namespace App\Enums;

/**
 * Where one requirement stands for one application.
 *
 * A missing paper usually has no row at all; only the two states that carry
 * meaning are stored, so a cleared tick removes the row rather than keeping a
 * false. A row is kept with the missing status when it holds a remark typed
 * before the paper arrived.
 */
enum ClearanceRequirementStatus: string
{
    case Missing = 'missing';

    case Received = 'received';

    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::Missing => 'Missing',
            self::Received => 'Received',
            self::NotApplicable => 'Not applicable',
        };
    }
}
