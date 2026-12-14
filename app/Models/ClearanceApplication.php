<?php

namespace App\Models;

use App\Enums\ClearanceRequirement;
use App\Enums\ClearanceRequirementStatus;
use App\Enums\ClearanceStage;
use App\Enums\ClearanceStatement;
use Database\Factories\ClearanceApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One land transfer clearance filed with the municipal agrarian reform office.
 *
 * @property int $id
 * @property string $reference
 * @property string $transferor_name
 * @property string $transferee_name
 * @property array<int, string>|null $transferors
 * @property array<int, string>|null $transferees
 * @property ClearanceStatement|null $instrument
 * @property string|null $title_number
 * @property string|null $tax_declaration_number
 * @property string|null $survey_number
 * @property string|null $lot_number
 * @property string|null $location
 * @property string $area_hectares
 * @property ClearanceStage $stage
 * @property Carbon $filed_on
 * @property Carbon|null $certified_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, ClearanceRequirementCheck> $requirements
 * @property-read Collection<int, ClearanceStatementCheck> $statementChecks
 * @property-read Collection<int, ClearanceMarpoCheck> $marpoChecks
 */
#[Fillable(['reference', 'transferor_name', 'transferee_name', 'transferors', 'transferees', 'instrument', 'title_number', 'tax_declaration_number', 'survey_number', 'lot_number', 'location', 'area_hectares', 'stage', 'filed_on', 'certified_on'])]
class ClearanceApplication extends Model
{
    /** @use HasFactory<ClearanceApplicationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'area_hectares' => 'decimal:4',
            'stage' => ClearanceStage::class,
            'filed_on' => 'date',
            'certified_on' => 'date',
            'transferors' => 'array',
            'transferees' => 'array',
            'instrument' => ClearanceStatement::class,
        ];
    }

    /**
     * Keep the two single-name columns in step with the party lists.
     *
     * A transfer always has at least one name on each side, so the first one
     * is written to the plain column the queue, the search and the headings
     * read, and the whole list is written to the JSON column beside it.
     *
     * The fallback covers rows and factories that only ever set the plain
     * column, and it applies only when no list was submitted at all. An
     * explicitly empty list stays empty: an instrument like a settlement of an
     * estate has nobody to name on the transferring side.
     */
    protected static function booted(): void
    {
        static::saving(function (self $application): void {
            $transferors = self::partyNames(
                $application->transferors,
                $application->transferor_name,
                $application->isDirty('transferors'),
            );

            $application->transferors = $transferors;
            $application->transferor_name = $transferors[0] ?? '';

            $transferees = self::partyNames(
                $application->transferees,
                $application->transferee_name,
                $application->isDirty('transferees'),
            );

            $application->transferees = $transferees;
            $application->transferee_name = $transferees[0] ?? '';
        });
    }

    /**
     * Get the checklist rows for this application.
     *
     * @return HasMany<ClearanceRequirementCheck, $this>
     */
    public function requirements(): HasMany
    {
        return $this->hasMany(ClearanceRequirementCheck::class);
    }

    /**
     * Get the per-statement marks inside the affidavits.
     *
     * @return HasMany<ClearanceStatementCheck, $this>
     */
    public function statementChecks(): HasMany
    {
        return $this->hasMany(ClearanceStatementCheck::class);
    }

    /**
     * Get the statements ticked on LTC Form No. 2.
     *
     * @return HasMany<ClearanceMarpoCheck, $this>
     */
    public function marpoChecks(): HasMany
    {
        return $this->hasMany(ClearanceMarpoCheck::class);
    }

    /**
     * Whether every required paper is in, with the conditional ones counted as
     * satisfied when they were set aside as not applicable.
     *
     * This is the gate on issuing LTC Form No. 2, so it is kept on the model
     * rather than on the page that happens to show it.
     */
    public function isRequirementsComplete(): bool
    {
        $statuses = [];

        foreach ($this->requirements as $check) {
            $statuses[$check->requirement->value] = $check->status;
        }

        foreach (ClearanceRequirement::cases() as $requirement) {
            $status = $statuses[$requirement->value] ?? ClearanceRequirementStatus::Missing;

            if (! in_array($status, [ClearanceRequirementStatus::Received, ClearanceRequirementStatus::NotApplicable], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The area as typed, without padding or a trailing zero run.
     */
    public function formattedArea(): string
    {
        return rtrim(rtrim(number_format((float) $this->area_hectares, 4, '.', ''), '0'), '.');
    }

    /**
     * The numbers that identify the parcel, as one line, or null when none
     * have been entered.
     */
    public function landNumbers(): ?string
    {
        $parts = array_filter([
            filled($this->tax_declaration_number) ? 'TD No. '.$this->tax_declaration_number : null,
            filled($this->survey_number) ? 'Survey No. '.$this->survey_number : null,
            filled($this->lot_number) ? 'Lot No. '.$this->lot_number : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Every transferor on file, oldest first.
     *
     * @return array<int, string>
     */
    public function transferorNames(): array
    {
        return $this->transferors ?: ($this->transferor_name !== '' ? [$this->transferor_name] : []);
    }

    /**
     * Every transferee on file, oldest first.
     *
     * @return array<int, string>
     */
    public function transfereeNames(): array
    {
        return $this->transferees ?: ($this->transferee_name !== '' ? [$this->transferee_name] : []);
    }

    /**
     * The transferors as one line: "Ana Cruz", "Ana Cruz and Ben Cruz", or
     * "Ana Cruz, Ben Cruz and Cita Cruz".
     *
     * LTC Form No. 2 sets the registered owner in capitals, which the caller
     * asks for; everything else reads the names as they were filed.
     */
    public function transferorsLabel(bool $uppercase = false): string
    {
        $label = self::joinNames($this->transferorNames());

        return $uppercase ? Str::upper($label) : $label;
    }

    /**
     * The transferees as one line, read the same way as the transferors.
     */
    public function transfereesLabel(): string
    {
        return self::joinNames($this->transfereeNames());
    }

    /**
     * Both sides as one line: "Ana Cruz to Ben Reyes". When the instrument
     * names no transferor — a settlement of the estate, a self-adjudication —
     * the line is just the transferees, rather than a dash in mid-sentence.
     */
    public function partiesLine(): string
    {
        $transferees = $this->transfereesLabel();

        return $this->transferorNames() === []
            ? $transferees
            : $this->transferorsLabel().' to '.$transferees;
    }

    /**
     * Trim a submitted list and drop the empty rows, so a removed name does
     * not survive as a blank.
     *
     * @param  array<int, string|null>  $names
     * @return array<int, string>
     */
    public static function cleanNames(array $names): array
    {
        $cleaned = [];

        foreach ($names as $name) {
            $name = trim((string) $name);

            if ($name !== '') {
                $cleaned[] = $name;
            }
        }

        return $cleaned;
    }

    /**
     * Resolve the list to store from the submitted names, falling back to the
     * single name column only when the caller submitted no list at all.
     *
     * @param  array<int, string>|null  $names
     * @return array<int, string>
     */
    private static function partyNames(?array $names, ?string $fallback, bool $submitted): array
    {
        $names = self::cleanNames($names ?? []);

        if ($names !== [] || $submitted) {
            return $names;
        }

        return self::cleanNames([$fallback]);
    }

    /**
     * @param  array<int, string>  $names
     */
    private static function joinNames(array $names): string
    {
        if ($names === []) {
            return '—';
        }

        if (count($names) === 1) {
            return $names[0];
        }

        $last = array_pop($names);

        return implode(', ', $names).' and '.$last;
    }
}
