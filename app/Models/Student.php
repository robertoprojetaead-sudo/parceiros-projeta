<?php

namespace App\Models;

use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * cpf/rg são gravados cifrados em repouso (LGPD). `cpf_hash` é um hash
 * determinístico mantido automaticamente abaixo — a cifra usa IV aleatório,
 * então uma constraint unique direto em `cpf` nunca pegaria duplicata.
 *
 * @property int $id
 * @property string $full_name
 * @property Carbon|null $birth_date
 * @property string $cpf
 * @property string $cpf_hash
 * @property string|null $rg
 * @property string|null $birthplace
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address_street
 * @property string|null $address_number
 * @property string|null $address_complement
 * @property string|null $address_neighborhood
 * @property string|null $address_city
 * @property string|null $address_state
 * @property string|null $address_zipcode
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'full_name', 'birth_date', 'cpf', 'rg', 'birthplace', 'phone', 'email',
    'address_street', 'address_number', 'address_complement', 'address_neighborhood',
    'address_city', 'address_state', 'address_zipcode',
])]
#[Hidden(['cpf_hash'])]
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $student): void {
            if ($student->isDirty('cpf')) {
                $student->cpf_hash = hash('sha256', preg_replace('/\D/', '', $student->cpf) ?? '');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'cpf' => 'encrypted',
            'rg' => 'encrypted',
        ];
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
