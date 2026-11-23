<?php

namespace App\Enums;

/**
 * The only two steps DARMOIS handles under A.O. No. 04, s. 2021: what the
 * municipal office does. The provincial steps — payment, LTID verification,
 * legal review and the PARPO II signature — happen outside this app.
 *
 * Approval of Sale under A.O. No. 08 is a separate procedure and is not part
 * of this clearance.
 */
enum ClearanceStage: string
{
    case Receiving = 'receiving';

    case Certified = 'certified';

    public function label(): string
    {
        return match ($this) {
            self::Receiving => 'Receiving requirements',
            self::Certified => 'LTC Form No. 2 issued',
        };
    }

    public function office(): string
    {
        return match ($this) {
            self::Receiving => 'MARO receiving',
            self::Certified => 'MARPO',
        };
    }

    public function output(): string
    {
        return match ($this) {
            self::Receiving => 'Complete requirements folder',
            self::Certified => 'MARPO certification released to the client',
        };
    }

    public function position(): int
    {
        return match ($this) {
            self::Receiving => 0,
            self::Certified => 1,
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Receiving => self::Certified,
            self::Certified => null,
        };
    }

    public function previous(): ?self
    {
        return match ($this) {
            self::Receiving => null,
            self::Certified => self::Receiving,
        };
    }
}
