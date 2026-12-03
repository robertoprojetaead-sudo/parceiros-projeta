<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use App\Enums\SchoolClassStatus;
use Database\Factories\SchoolClassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * "Turma" no dossiê — nomeado SchoolClass porque `Class` é palavra reservada em PHP.
 *
 * @property int $id
 * @property int $course_id
 * @property string $name
 * @property string|null $code
 * @property Carbon|null $start_date
 * @property Carbon|null $expected_end_date
 * @property Carbon|null $actual_end_date
 * @property int|null $duration_months
 * @property SchoolClassStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $relevant_enrollments_count Só presente quando a query usa withCount() (listagem) — ver SchoolClassController::index().
 * @property-read int|null $issued_enrollments_count Idem.
 * @property bool|null $ready_to_complete Calculado sob demanda — ver SchoolClassController::index()/isReadyToComplete().
 */
#[Fillable(['course_id', 'name', 'code', 'start_date', 'expected_end_date', 'actual_end_date', 'duration_months', 'status'])]
class SchoolClass extends Model
{
    /** @use HasFactory<SchoolClassFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'expected_end_date' => 'date',
            'actual_end_date' => 'date',
            'status' => SchoolClassStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * Pronta para ser encerrada: toda matrícula relevante (ignora Evadida e
     * Trancada — não bloqueiam o encerramento) já tem certificado emitido.
     * Turmas sem nenhuma matrícula relevante ou já concluídas não contam.
     */
    public function isReadyToComplete(): bool
    {
        if ($this->status === SchoolClassStatus::Completed) {
            return false;
        }

        $relevantEnrollments = $this->enrollments()
            ->relevantForCompletion()
            ->with('certificate')
            ->get();

        if ($relevantEnrollments->isEmpty()) {
            return false;
        }

        return $relevantEnrollments->every(
            fn (Enrollment $enrollment) => $enrollment->certificate?->status === CertificateStatus::Issued
        );
    }
}
