<?php

namespace App\Models;

use App\Enums\MarpoCertificationItem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One statement ticked on LTC Form No. 2 for one application.
 *
 * A statement nobody ticked has no row at all, so clearing a tick deletes the
 * row rather than storing a false.
 *
 * @property int $id
 * @property int $clearance_application_id
 * @property MarpoCertificationItem $item
 * @property string|null $remark
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ClearanceApplication $application
 */
#[Fillable(['clearance_application_id', 'item', 'remark'])]
class ClearanceMarpoCheck extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item' => MarpoCertificationItem::class,
        ];
    }

    /**
     * Get the application the tick belongs to.
     *
     * @return BelongsTo<ClearanceApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(ClearanceApplication::class, 'clearance_application_id');
    }
}
