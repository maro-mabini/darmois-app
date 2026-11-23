<?php

namespace App\Models;

use App\Enums\ClearanceRequirement;
use App\Enums\ClearanceRequirementStatus;
use App\Enums\ClearanceStage;
use Database\Factories\ClearanceApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One land transfer clearance filed with the municipal agrarian reform office.
 *
 * @property int $id
 * @property string $reference
 * @property string $transferor_name
 * @property string $transferee_name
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
#[Fillable(['reference', 'transferor_name', 'transferee_name', 'title_number', 'tax_declaration_number', 'survey_number', 'lot_number', 'location', 'area_hectares', 'stage', 'filed_on', 'certified_on'])]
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
        ];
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
}
