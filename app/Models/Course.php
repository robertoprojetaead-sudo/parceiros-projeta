<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $partner_id
 * @property int $course_type_id
 * @property int $billing_modality_id
 * @property string $name
 * @property int $workload_hours
 * @property string|null $coordinator_name
 * @property string $total_value
 * @property string $certification_percentage
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['partner_id', 'course_type_id', 'billing_modality_id', 'name', 'workload_hours', 'coordinator_name', 'total_value', 'certification_percentage'])]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'total_value' => 'decimal:2',
            'certification_percentage' => 'decimal:2',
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
     * @return BelongsTo<CourseType, $this>
     */
    public function courseType(): BelongsTo
    {
        return $this->belongsTo(CourseType::class);
    }

    /**
     * @return BelongsTo<BillingModality, $this>
     */
    public function billingModality(): BelongsTo
    {
        return $this->belongsTo(BillingModality::class);
    }

    /**
     * @return HasMany<SchoolClass, $this>
     */
    public function schoolClasses(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }
}
