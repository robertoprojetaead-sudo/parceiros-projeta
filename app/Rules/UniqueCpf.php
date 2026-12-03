<?php

namespace App\Rules;

use App\Models\Student;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Student CPFs are stored encrypted with a random IV, so a plain `unique`
 * rule on the ciphertext column would never catch a duplicate. Uniqueness is
 * enforced against the deterministic `cpf_hash` column instead.
 */
class UniqueCpf implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        $exists = Student::query()
            ->where('cpf_hash', hash('sha256', $digits))
            ->when($this->ignoreId, fn ($query) => $query->where('id', '!=', $this->ignoreId))
            ->exists();

        if ($exists) {
            $fail('Este CPF já está cadastrado.');
        }
    }
}
