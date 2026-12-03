<script setup lang="ts">
import DateInput from '@/components/DateInput.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { toDateInputValue, todayInputValue } from '@/lib/utils';
import type { Enrollment } from '@/types';

defineProps<{
    enrollment?: Enrollment;
    errors: Partial<Record<string, string>>;
    idPrefix?: string;
}>();

const today = todayInputValue();
</script>

<template>
    <div class="grid gap-4">
        <div class="grid gap-2">
            <Label :for="`${idPrefix ?? ''}enrollment_date`"
                >Data da matrícula</Label
            >
            <DateInput
                :id="`${idPrefix ?? ''}enrollment_date`"
                name="enrollment_date"
                :default-value="toDateInputValue(enrollment?.enrollment_date)"
                required
            />
            <InputError :message="errors.enrollment_date" />
        </div>

        <div class="grid gap-2">
            <Label :for="`${idPrefix ?? ''}payment_method`"
                >Forma de pagamento</Label
            >
            <Input
                :id="`${idPrefix ?? ''}payment_method`"
                name="payment_method"
                :default-value="enrollment?.payment_method ?? undefined"
                placeholder="Opcional"
            />
            <InputError :message="errors.payment_method" />
        </div>

        <div class="grid gap-2">
            <Label :for="`${idPrefix ?? ''}status`">Status</Label>
            <Select
                name="status"
                :default-value="enrollment?.status ?? 'active'"
            >
                <SelectTrigger :id="`${idPrefix ?? ''}status`" class="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="active">Ativa</SelectItem>
                    <SelectItem value="graduating">Concluinte</SelectItem>
                    <SelectItem value="dropped_out">Evadida</SelectItem>
                    <SelectItem value="on_hold">Trancada</SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.status" />
        </div>

        <template v-if="enrollment">
            <div class="grid gap-2">
                <Label :for="`${idPrefix ?? ''}status_effective_date`"
                    >Data efetiva da mudança de status</Label
                >
                <DateInput
                    :id="`${idPrefix ?? ''}status_effective_date`"
                    name="status_effective_date"
                    :default-value="today"
                />
                <p class="text-xs text-muted-foreground">
                    Só vale se o status mudar. É a data usada na cobrança
                    mensal: quem sai no mês já não entra no boleto daquele mês.
                </p>
                <InputError :message="errors.status_effective_date" />
            </div>

            <div class="grid gap-2">
                <Label :for="`${idPrefix ?? ''}status_reason`"
                    >Motivo da mudança</Label
                >
                <Input
                    :id="`${idPrefix ?? ''}status_reason`"
                    name="status_reason"
                    placeholder="Opcional, fica no histórico da matrícula"
                />
                <InputError :message="errors.status_reason" />
            </div>
        </template>
    </div>
</template>
