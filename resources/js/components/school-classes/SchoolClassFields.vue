<script setup lang="ts">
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
import type { CourseOption, SchoolClass } from '@/types';

defineProps<{
    schoolClass?: SchoolClass;
    courses: CourseOption[];
    errors: Partial<Record<string, string>>;
}>();
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2 sm:col-span-2">
            <Label for="name">Nome da turma</Label>
            <Input
                id="name"
                name="name"
                :default-value="schoolClass?.name"
                required
                placeholder="Nome da turma"
            />
            <InputError :message="errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="course_id">Curso</Label>
            <Select
                name="course_id"
                :default-value="schoolClass?.course_id?.toString()"
            >
                <SelectTrigger id="course_id" class="w-full">
                    <SelectValue placeholder="Selecione o curso" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="course in courses"
                        :key="course.id"
                        :value="course.id.toString()"
                    >
                        {{ course.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.course_id" />
        </div>

        <div class="grid gap-2">
            <Label for="code">Código</Label>
            <Input
                id="code"
                name="code"
                :default-value="schoolClass?.code ?? undefined"
                placeholder="Opcional"
            />
            <InputError :message="errors.code" />
        </div>

        <div class="grid gap-2">
            <Label for="status">Status</Label>
            <Select
                name="status"
                :default-value="schoolClass?.status ?? 'planned'"
            >
                <SelectTrigger id="status" class="w-full">
                    <SelectValue placeholder="Selecione o status" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="planned">Planejada</SelectItem>
                    <SelectItem value="in_progress">Em andamento</SelectItem>
                    <SelectItem value="completed">Concluída</SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.status" />
        </div>

        <div class="grid gap-2">
            <Label for="start_date">Início das aulas</Label>
            <Input
                id="start_date"
                type="date"
                name="start_date"
                :default-value="toDateInputValue(schoolClass?.start_date)"
            />
            <InputError :message="errors.start_date" />
        </div>

        <div class="grid gap-2">
            <Label for="expected_end_date">Término previsto</Label>
            <Input
                id="expected_end_date"
                type="date"
                name="expected_end_date"
                :default-value="
                    toDateInputValue(schoolClass?.expected_end_date)
                "
            />
            <InputError :message="errors.expected_end_date" />
        </div>

        <div class="grid gap-2">
            <Label for="actual_end_date">Término real</Label>
            <Input
                id="actual_end_date"
                type="date"
                name="actual_end_date"
                :default-value="toDateInputValue(schoolClass?.actual_end_date)"
            />
            <InputError :message="errors.actual_end_date" />
        </div>

        <div class="grid gap-2">
            <Label for="duration_months">Duração (meses)</Label>
            <Input
                id="duration_months"
                type="number"
                name="duration_months"
                min="1"
                max="120"
                :default-value="schoolClass?.duration_months ?? undefined"
                placeholder="Ex.: 18"
            />
            <InputError :message="errors.duration_months" />
        </div>
    </div>
</template>
