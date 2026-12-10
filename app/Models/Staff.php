<?php

namespace App\Models;

use Database\Factories\StaffFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A member of the municipal office's personnel.
 *
 * @property int $id
 * @property string $name
 * @property string $position
 * @property string|null $designation
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'position', 'designation'])]
class Staff extends Model
{
    /** @use HasFactory<StaffFactory> */
    use HasFactory;

    /**
     * The title the post is held under, which signs LTC Form No. 2.
     */
    public const MARPO = 'Municipal Agrarian Reform Program Officer';

    /**
     * The title an officer in charge signs LTC Form No. 2 under.
     */
    public const OIC_MARPO = 'OIC - Municipal Agrarian Reform Program Officer';

    /**
     * The office personnel are one roster, not a table of staffs.
     */
    protected $table = 'staff';

    /**
     * The officer who signs LTC Form No. 2, or null while none is recorded.
     *
     * Either the position or the designation may carry one of the two MARPO
     * titles: an officer in charge signs in the same capacity as the officer
     * appointed to the post, so both qualify. The earliest recorded row wins,
     * so the form carries the same signatory from print to print.
     *
     * The roster is a handful of rows, so it is matched in PHP: that way the
     * form applies exactly the comparison the settings page shows, instead of
     * a second, weaker one written in SQL.
     */
    public static function signatory(): ?self
    {
        return self::query()
            ->orderBy('id')
            ->get()
            ->first(fn (self $staff): bool => $staff->isSignatory());
    }

    /**
     * Whether this person's position or designation makes them the signatory.
     */
    public function isSignatory(): bool
    {
        $titles = [self::normaliseTitle(self::MARPO), self::normaliseTitle(self::OIC_MARPO)];

        return in_array(self::normaliseTitle($this->position), $titles, true)
            || in_array(self::normaliseTitle($this->designation), $titles, true);
    }

    /**
     * Put a title in one shape so a typo of punctuation does not cost the
     * form its signatory: case, the kind of dash, the spacing around it and
     * any doubled spaces all stop mattering.
     */
    private static function normaliseTitle(?string $title): string
    {
        // Word processors, copy-paste and phone keyboards each bring their own
        // dash: en dash, em dash, non-breaking hyphen, minus sign.
        $title = str_replace(['‐', '‑', '‒', '–', '—', '―', '−'], '-', mb_strtolower(trim((string) $title)));
        $title = preg_replace('/\s+/', ' ', $title) ?? $title;
        $title = preg_replace('/\s*-\s*/', ' - ', $title) ?? $title;

        return trim($title);
    }

    /**
     * The title printed under the signature line.
     */
    public function signatureTitle(): string
    {
        $designation = trim((string) $this->designation);

        return $designation !== '' ? $designation : $this->position;
    }
}
