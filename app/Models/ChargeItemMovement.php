<?php

namespace App\Models;

use App\Enums\ChargeItemMovementType;
use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Aluno que entrou ou saiu de uma turma na competência do boleto mensal,
 * gravado no fechamento (ver MonthlyChargeGenerator).
 *
 * @property int $id
 * @property int $charge_item_id
 * @property int $enrollment_id
 * @property ChargeItemMovementType $movement
 * @property EnrollmentStatus|null $status_at_close
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['charge_item_id', 'enrollment_id', 'movement', 'status_at_close'])]
class ChargeItemMovement extends Model
{
    protected function casts(): array
    {
        return [
            'movement' => ChargeItemMovementType::class,
            'status_at_close' => EnrollmentStatus::class,
        ];
    }

    /**
     * @return BelongsTo<ChargeItem, $this>
     */
    public function chargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class);
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }
}
