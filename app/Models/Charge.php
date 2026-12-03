<?php

namespace App\Models;

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeType;
use Database\Factories\ChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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
 * @property int|null $course_id
 * @property int|null $school_class_id
 * @property int|null $enrollment_id
 * @property ChargeType $type
 * @property Carbon|null $reference_month
 * @property string $base_value
 * @property string $applied_percentage
 * @property string $charged_value
 * @property int|null $active_count
 * @property string $settlement_amount
 * @property string|null $previous_charged_value
 * @property int|null $previous_active_count
 * @property Carbon|null $due_date
 * @property string|null $asaas_charge_id
 * @property string|null $boleto_url
 * @property string|null $asaas_description
 * @property ChargeAsaasStatus $asaas_status
 * @property Carbon|null $held_at
 * @property array<int, string>|null $hold_reasons
 * @property Carbon|null $released_at
 * @property int|null $released_by
 * @property Carbon|null $report_sent_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['partner_id', 'course_id', 'school_class_id', 'enrollment_id', 'type', 'reference_month', 'base_value', 'applied_percentage', 'charged_value', 'due_date', 'asaas_charge_id', 'boleto_url', 'asaas_status', 'created_by', 'active_count', 'settlement_amount', 'previous_charged_value', 'previous_active_count', 'held_at', 'hold_reasons', 'released_at', 'released_by', 'asaas_description', 'report_sent_at'])]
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
            'settlement_amount' => 'decimal:2',
            'previous_charged_value' => 'decimal:2',
            'held_at' => 'datetime',
            'hold_reasons' => 'array',
            'released_at' => 'datetime',
            'report_sent_at' => 'datetime',
        ];
    }

    /**
     * Nome curto da cobrança para e-mails e telas: o curso, ou a competência
     * quando é o boleto mensal consolidado da instituição (vários cursos).
     */
    public function label(): string
    {
        if ($this->school_class_id === null && $this->type === ChargeType::Monthly && $this->reference_month) {
            return 'competência '.$this->reference_month->format('m/Y');
        }

        return $this->course_id !== null ? $this->course->name : 'Cobrança #'.$this->id;
    }

    /**
     * Boleto mensal calculado mas retido (ainda não enviado ao Asaas),
     * aguardando alguém confirmar — ver App\Services\Charges\ChargeHoldPolicy.
     */
    public function isAwaitingRelease(): bool
    {
        return $this->held_at !== null
            && $this->released_at === null
            && $this->asaas_status !== ChargeAsaasStatus::Cancelled;
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Builder<Charge>
     */
    public function scopeAwaitingRelease(Builder $query): Builder
    {
        return $query->whereNotNull('held_at')
            ->whereNull('released_at')
            ->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled);
    }

    /**
     * Linhas por turma do boleto mensal consolidado.
     *
     * @return HasMany<ChargeItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ChargeItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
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
        return $this->belongsToMany(Enrollment::class, 'charge_enrollment')
            ->withPivot('charge_item_id', 'amount', 'settlement_amount');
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
