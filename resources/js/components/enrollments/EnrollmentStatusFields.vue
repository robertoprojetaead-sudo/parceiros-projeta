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
import { toDateInputValue } from '@/lib/utils';
import type { Enrollment } from '@/types';

defineProps<{
    enrollment?: Enrollment;
    errors: Partial<Record<string, string>>;
    idPrefix?: string;
}>();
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
    </div>
</template>
