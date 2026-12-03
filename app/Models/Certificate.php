<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use Database\Factories\CertificateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Os campos *_snapshot travam o que foi impresso no momento da emissão — se o
 * cadastro do curso mudar depois, o certificado já emitido não é afetado.
 *
 * @property int $id
 * @property int $enrollment_id
 * @property int|null $charge_id
 * @property CertificateStatus $status
 * @property Carbon $requested_at
 * @property Carbon|null $issued_at
 * @property int|null $requested_by
 * @property string|null $file_path
 * @property string|null $student_name_snapshot
 * @property string|null $course_name_snapshot
 * @property int|null $workload_hours_snapshot
 * @property string|null $coordinator_name_snapshot
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['enrollment_id', 'charge_id', 'status', 'requested_at', 'issued_at', 'requested_by', 'file_path', 'student_name_snapshot', 'course_name_snapshot', 'workload_hours_snapshot', 'coordinator_name_snapshot'])]
class Certificate extends Model
{
    /** @use HasFactory<CertificateFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => CertificateStatus::class,
            'requested_at' => 'datetime',
            'issued_at' => 'datetime',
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
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }
}
