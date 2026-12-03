<script setup lang="ts">
import {
    DateFormatter,
    getLocalTimeZone,
    parseDate,
    today,
} from '@internationalized/date';
import type { DateValue } from '@internationalized/date';
import { Calendar as CalendarIcon } from '@lucide/vue';
import { computed, ref, shallowRef, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        id?: string;
        name: string;
        defaultValue?: string | null;
        required?: boolean;
        placeholder?: string;
    }>(),
    {
        placeholder: 'Selecione uma data',
    },
);

const formatter = new DateFormatter('pt-BR', { dateStyle: 'long' });

const date = shallowRef<DateValue | undefined>(
    props.defaultValue ? parseDate(props.defaultValue) : undefined,
);
const open = ref(false);

/**
 * Mês/ano exibido ao abrir o calendário — parte da data já escolhida (edição)
 * em vez de sempre partir do mês atual, que obrigava a voltar anos no clique
 * a clique para datas como nascimento.
 */
const calendarView = shallowRef<DateValue>(
    date.value ?? today(getLocalTimeZone()),
);

watch(open, (isOpen) => {
    if (isOpen) {
        calendarView.value = date.value ?? today(getLocalTimeZone());
    }
});

const isoValue = computed(() => date.value?.toString() ?? '');
const label = computed(() =>
    date.value
        ? formatter.format(date.value.toDate(getLocalTimeZone()))
        : props.placeholder,
);

function select(value: DateValue | undefined) {
    date.value = value;
    open.value = false;
}

function clear() {
    date.value = undefined;
    open.value = false;
}
</script>

<template>
    <input
        type="date"
        class="sr-only"
        tabindex="-1"
        aria-hidden="true"
        :name="name"
        :required="required"
        :value="isoValue"
    />
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                :id="id"
                type="button"
                variant="outline"
                :class="
                    cn(
                        'w-full justify-start gap-2 font-normal',
                        !date && 'text-muted-foreground',
                    )
                "
            >
                <CalendarIcon class="size-4" />
                {{ label }}
            </Button>
        </PopoverTrigger>
        <PopoverContent class="w-auto p-0" align="start">
            <Calendar
                v-model:placeholder="calendarView"
                :model-value="date"
                locale="pt-BR"
                layout="month-and-year"
                initial-focus
                @update:model-value="select"
            />
            <div v-if="!required && date" class="border-t p-2">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="w-full"
                    @click="clear"
                >
                    Limpar
                </Button>
            </div>
        </PopoverContent>
    </Popover>
</template>
