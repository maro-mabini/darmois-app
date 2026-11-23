<?php

namespace App\Models;

use App\Enums\ClearanceRequirement;
use App\Enums\ClearanceRequirementStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where one requirement stands for one clearance application.
 *
 * A paper that is missing normally has no row at all, so clearing a tick
 * deletes the row rather than storing a false. The one exception is a note or
 * an instrument name kept before the paper arrives: that row stays with the
 * missing status.
 *
 * @property int $id
 * @property int $clearance_application_id
 * @property ClearanceRequirement $requirement
 * @property ClearanceRequirementStatus $status
 * @property string|null $remark
 * @property string|null $other_instrument
 * @property Carbon|null $received_on
 * @property Carbon|null $issued_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ClearanceApplication $application
 */
#[Fillable(['clearance_application_id', 'requirement', 'status', 'remark', 'other_instrument', 'received_on', 'issued_on'])]
class ClearanceRequirementCheck extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requirement' => ClearanceRequirement::class,
            'status' => ClearanceRequirementStatus::class,
            'received_on' => 'date',
            'issued_on' => 'date',
        ];
    }

    /**
     * Get the application the check belongs to.
     *
     * @return BelongsTo<ClearanceApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(ClearanceApplication::class, 'clearance_application_id');
    }
}
