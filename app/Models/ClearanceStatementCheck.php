<?php

namespace App\Models;

use App\Enums\ClearanceStatement;
use App\Enums\ClearanceStatementStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where one statement inside an affidavit stands for one application.
 *
 * A statement nobody has looked at has no row at all, so clearing a mark
 * deletes the row rather than storing a false.
 *
 * @property int $id
 * @property int $clearance_application_id
 * @property ClearanceStatement $statement
 * @property ClearanceStatementStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ClearanceApplication $application
 */
#[Fillable(['clearance_application_id', 'statement', 'status'])]
class ClearanceStatementCheck extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statement' => ClearanceStatement::class,
            'status' => ClearanceStatementStatus::class,
        ];
    }

    /**
     * Get the application the mark belongs to.
     *
     * @return BelongsTo<ClearanceApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(ClearanceApplication::class, 'clearance_application_id');
    }
}
