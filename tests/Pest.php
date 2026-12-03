<?php

use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function userWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * Cobrança mensal consolidada PAGA cobrindo as matrículas dadas, com a parte
 * de cada aluno = o valor integral dele (valor do curso × percentual), ou o
 * valor informado. Usada para liberar o certificado nos testes (a trava da
 * modalidade mensal é o saldo do aluno zerado).
 *
 * @param  list<Enrollment>  $enrollments
 */
function paidMonthlyChargeCovering(array $enrollments, ?string $amountPerStudent = null, bool $paid = true, ?string $referenceMonth = null): Charge
{
    $schoolClass = $enrollments[0]->schoolClass()->with('course')->first();
    $course = $schoolClass->course;
    $perStudent = $amountPerStudent ?? number_format(round((float) $course->total_value * (float) $course->certification_percentage / 100, 2), 2, '.', '');

    $factory = Charge::factory()->monthly();
    $charge = ($paid ? $factory->paid() : $factory)->create([
        'partner_id' => $course->partner_id,
        'course_id' => $course->id,
        'school_class_id' => null,
        'reference_month' => $referenceMonth ?? now()->startOfMonth(),
        'charged_value' => (float) $perStudent * count($enrollments),
    ]);

    foreach ($enrollments as $enrollment) {
        $charge->enrollments()->attach($enrollment->id, ['amount' => $perStudent]);
    }

    return $charge;
}
