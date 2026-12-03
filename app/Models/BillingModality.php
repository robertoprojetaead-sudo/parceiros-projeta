<?php

namespace App\Models;

use App\Enums\ChargeType;
use Database\Factories\BillingModalityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * `charge_type` nulo significa que esta modalidade ainda não está associada a
 * um comportamento de cobrança (única/mensal) — nenhum botão de gerar
 * cobrança fica habilitado para cursos com essa modalidade até isso ser
 * configurado.
 *
 * @property int $id
 * @property string $name
 * @property ChargeType|null $charge_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'charge_type'])]
class BillingModality extends Model
{
    /** @use HasFactory<BillingModalityFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'charge_type' => ChargeType::class,
        ];
    }

    /**
     * @return HasMany<Course, $this>
     */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }
}
