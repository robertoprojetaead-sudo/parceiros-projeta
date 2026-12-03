<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Enums\EnrollmentStatusChangeSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Uma mudança de status de matrícula. `effective_date` é a data que vale
 * para a cobrança: a matrícula conta como ativa numa competência se o status
 * em vigor no último dia do mês for Ativa ou Concluinte
 * (ver App\Services\Billing\EnrollmentStatusTimeline).
 *
 * @property int $id
 * @property int $enrollment_id
 * @property int $student_id
 * @property int $school_class_id
 * @property EnrollmentStatus|null $from_status
 * @property EnrollmentStatus $to_status
 * @property Carbon $effective_date
 * @property int|null $recorded_by
 * @property string|null $reason
 * @property EnrollmentStatusChangeSource $source
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['enrollment_id', 'student_id', 'school_class_id', 'from_status', 'to_status', 'effective_date', 'recorded_by', 'reason', 'source'])]
class EnrollmentStatusHistory extends Model
{
    protected function casts(): array
    {
        return [
            'from_status' => EnrollmentStatus::class,
            'to_status' => EnrollmentStatus::class,
            'effective_date' => 'date',
            'source' => EnrollmentStatusChangeSource::class,
        ];
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
