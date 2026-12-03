<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { formatCurrency, formatMonthYear } from '@/lib/utils';
import { edit } from '@/routes/charges';
import type { Charge } from '@/types';

defineProps<{
    charges: Charge[];
}>();
</script>

<template>
    <div
        v-if="charges.length > 0"
        class="flex flex-col gap-2 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-800 dark:bg-red-950/60 dark:text-red-100"
    >
        <div class="font-semibold uppercase">Alerta: confirmar boleto</div>
        <p>
            {{ charges.length }} boleto(s) retido(s) por variação grande ou
            valor zerado. Nada foi enviado ao parceiro até a confirmação.
        </p>
        <ul class="flex flex-col gap-1">
            <li v-for="charge in charges" :key="charge.id">
                <Link
                    :href="edit(charge)"
                    class="font-medium underline underline-offset-4"
                >
                    {{ charge.partner?.name ?? 'Parceiro' }}
                    <template v-if="charge.reference_month">
                        — {{ formatMonthYear(charge.reference_month) }}
                    </template>
                    — {{ formatCurrency(charge.charged_value) }}
                </Link>
                <div
                    v-if="charge.hold_reasons?.length"
                    class="text-xs opacity-80"
                >
                    {{ charge.hold_reasons.join(' ') }}
                </div>
            </li>
        </ul>
    </div>
</template>
