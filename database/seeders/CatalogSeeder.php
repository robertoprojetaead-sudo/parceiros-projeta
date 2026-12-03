<?php

namespace Database\Seeders;

use App\Enums\ChargeType;
use App\Models\BillingModality;
use App\Models\CourseType;
use Illuminate\Database\Seeder;

/**
 * Valores iniciais dos catálogos abertos — o dossiê é explícito que outros
 * tipos de curso e modalidades de cobrança vão aparecer, então isto é dado,
 * não enum fixo em código. `charge_type` liga cada modalidade inicial ao
 * comportamento de cobrança que ela aciona (App\Enums\ChargeType).
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Curso livre', 'Pós-graduação'] as $name) {
            CourseType::firstOrCreate(['name' => $name]);
        }

        $billingModalities = [
            'À vista' => ChargeType::Single,
            'Mensal' => ChargeType::Monthly,
        ];

        foreach ($billingModalities as $name => $chargeType) {
            BillingModality::updateOrCreate(['name' => $name], ['charge_type' => $chargeType]);
        }
    }
}
