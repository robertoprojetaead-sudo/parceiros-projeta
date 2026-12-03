<script setup lang="ts">
import { Form, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ChargeController from '@/actions/App/Http/Controllers/ChargeController';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatCurrency, formatMonthYear } from '@/lib/utils';
import { edit } from '@/routes/charges';
import type { Charge } from '@/types';

defineProps<{
    charges: Charge[];
}>();

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('charges.manage'),
);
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
        <ul class="flex flex-col gap-3">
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
                <div v-if="canManage" class="mt-2 flex flex-wrap gap-2">
                    <Form
                        v-if="Number(charge.charged_value) > 0"
                        v-bind="ChargeController.release.form(charge)"
                        v-slot="{ processing }"
                    >
                        <Button type="submit" size="sm" :disabled="processing">
                            <Spinner v-if="processing" />
                            Confirmar
                        </Button>
                    </Form>
                    <Form
                        v-bind="ChargeController.recalculate.form(charge)"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            class="border-red-300 bg-white text-red-900 hover:bg-red-100 dark:border-red-800 dark:bg-transparent dark:text-red-100 dark:hover:bg-red-900/40"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Recalcular
                        </Button>
                    </Form>
                    <Button
                        as-child
                        size="sm"
                        variant="link"
                        class="text-red-900 dark:text-red-100"
                    >
                        <Link :href="edit(charge)">Ver detalhes</Link>
                    </Button>
                </div>
            </li>
        </ul>
    </div>
</template>
