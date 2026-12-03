<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Linha de uma turma dentro do boleto mensal consolidado da instituição —
 * guarda a memória do cálculo daquela turma na competência.
 *
 * @property int $id
 * @property int $charge_id
 * @property int $course_id
 * @property int $school_class_id
 * @property int $month_index
 * @property bool $is_final
 * @property string $course_total_value
 * @property string $applied_percentage
 * @property int $duration_months
 * @property string $per_student_value
 * @property int $active_count
 * @property int $entries_count
 * @property int $exits_count
 * @property int $on_hold_exits_count
 * @property string $installment_amount
 * @property string $settlement_amount
 * @property string $amount
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['charge_id', 'course_id', 'school_class_id', 'month_index', 'is_final', 'course_total_value', 'applied_percentage', 'duration_months', 'per_student_value', 'active_count', 'entries_count', 'exits_count', 'on_hold_exits_count', 'installment_amount', 'settlement_amount', 'amount'])]
class ChargeItem extends Model
{
    protected function casts(): array
    {
        return [
            'is_final' => 'boolean',
            'course_total_value' => 'decimal:2',
            'applied_percentage' => 'decimal:2',
            'per_student_value' => 'decimal:2',
            'installment_amount' => 'decimal:2',
            'settlement_amount' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return HasMany<ChargeItemMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(ChargeItemMovement::class);
    }
}
