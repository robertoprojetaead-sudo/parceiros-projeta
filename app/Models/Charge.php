<?php

namespace App\Models;

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeType;
use Database\Factories\ChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * "Cobrança" no dossiê — a ponte com o Asaas. base_value/applied_percentage/
 * charged_value guardam a memória do cálculo mesmo que o percentual do curso
 * mude depois. Edição/cancelamento são sempre limitados pelo status_asaas
 * (ver App\Enums\ChargeAsaasStatus::canEdit()/canCancel()).
 *
 * @property int $id
 * @property int $partner_id
 * @property int $course_id
 * @property int|null $school_class_id
 * @property int|null $enrollment_id
 * @property ChargeType $type
 * @property Carbon|null $reference_month
 * @property string $base_value
 * @property string $applied_percentage
 * @property string $charged_value
 * @property Carbon|null $due_date
 * @property string|null $asaas_charge_id
 * @property string|null $boleto_url
 * @property ChargeAsaasStatus $asaas_status
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['partner_id', 'course_id', 'school_class_id', 'enrollment_id', 'type', 'reference_month', 'base_value', 'applied_percentage', 'charged_value', 'due_date', 'asaas_charge_id', 'boleto_url', 'asaas_status', 'created_by'])]
class Charge extends Model
{
    /** @use HasFactory<ChargeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => ChargeType::class,
            'reference_month' => 'date',
            'base_value' => 'decimal:2',
            'applied_percentage' => 'decimal:2',
            'charged_value' => 'decimal:2',
            'due_date' => 'date',
            'asaas_status' => ChargeAsaasStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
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
     * @return HasMany<Certificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * Matrículas cobertas por uma cobrança em GRUPO (gerada em lote, várias
     * matrículas consolidadas em 1 boleto só) — só populada quando
     * `enrollment_id` é nulo. O fluxo individual continua usando `enrollment()`.
     *
     * @return BelongsToMany<Enrollment, $this>
     */
    public function enrollments(): BelongsToMany
    {
        return $this->belongsToMany(Enrollment::class, 'charge_enrollment');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<ChargeHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(ChargeHistory::class);
    }
}
