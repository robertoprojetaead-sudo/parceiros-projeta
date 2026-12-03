<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $school_class_id
 * @property Carbon $enrollment_date
 * @property string|null $payment_method
 * @property EnrollmentStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['student_id', 'school_class_id', 'enrollment_date', 'payment_method', 'status'])]
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'enrollment_date' => 'date',
            'status' => EnrollmentStatus::class,
        ];
    }

    /**
     * Matrículas que contam para o encerramento de uma turma (ver
     * SchoolClass::isReadyToComplete()) e para a quantidade de alunos usada
     * no cálculo da parcela mensal (ver MonthlyChargeGenerator) — Evadida e
     * Trancada nunca contam em nenhum dos dois casos.
     *
     * @param  Builder<Enrollment>  $query
     * @return Builder<Enrollment>
     */
    public function scopeRelevantForCompletion(Builder $query): Builder
    {
        return $query->whereNotIn('status', [EnrollmentStatus::DroppedOut, EnrollmentStatus::OnHold]);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return HasOne<Certificate, $this>
     */
    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * Cobranças em GRUPO (geradas em lote, cobrindo esta matrícula junto com
     * outras) — ver Charge::enrollments(). Complementa charges(), que só
     * enxerga cobranças individuais (fluxo antigo, 1 cobrança por matrícula).
     *
     * @return BelongsToMany<Charge, $this>
     */
    public function groupCharges(): BelongsToMany
    {
        return $this->belongsToMany(Charge::class, 'charge_enrollment')
            ->withPivot('charge_item_id', 'amount', 'settlement_amount');
    }

    /**
     * @return HasMany<EnrollmentStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(EnrollmentStatusHistory::class);
    }
}
