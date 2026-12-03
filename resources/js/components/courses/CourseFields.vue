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
import type { BillingModality, Course, CourseType, Partner } from '@/types';

defineProps<{
    course?: Course;
    partners: Pick<Partner, 'id' | 'name'>[];
    courseTypes: CourseType[];
    billingModalities: BillingModality[];
    errors: Partial<Record<string, string>>;
}>();
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2 sm:col-span-2">
            <Label for="name">Nome do curso</Label>
            <Input
                id="name"
                name="name"
                :default-value="course?.name"
                required
                placeholder="Nome do curso"
            />
            <InputError :message="errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="partner_id">Parceiro</Label>
            <Select
                name="partner_id"
                :default-value="course?.partner_id?.toString()"
            >
                <SelectTrigger id="partner_id" class="w-full">
                    <SelectValue placeholder="Selecione o parceiro" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="partner in partners"
                        :key="partner.id"
                        :value="partner.id.toString()"
                    >
                        {{ partner.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.partner_id" />
        </div>

        <div class="grid gap-2">
            <Label for="course_type_id">Tipo de curso</Label>
            <Select
                name="course_type_id"
                :default-value="course?.course_type_id?.toString()"
            >
                <SelectTrigger id="course_type_id" class="w-full">
                    <SelectValue placeholder="Selecione o tipo" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="courseType in courseTypes"
                        :key="courseType.id"
                        :value="courseType.id.toString()"
                    >
                        {{ courseType.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.course_type_id" />
        </div>

        <div class="grid gap-2">
            <Label for="billing_modality_id">Modalidade de cobrança</Label>
            <Select
                name="billing_modality_id"
                :default-value="course?.billing_modality_id?.toString()"
            >
                <SelectTrigger id="billing_modality_id" class="w-full">
                    <SelectValue placeholder="Selecione a modalidade" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="billingModality in billingModalities"
                        :key="billingModality.id"
                        :value="billingModality.id.toString()"
                    >
                        {{ billingModality.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.billing_modality_id" />
        </div>

        <div class="grid gap-2">
            <Label for="workload_hours">Carga horária (horas)</Label>
            <Input
                id="workload_hours"
                type="number"
                min="1"
                name="workload_hours"
                :default-value="course?.workload_hours"
                required
            />
            <InputError :message="errors.workload_hours" />
        </div>

        <div class="grid gap-2">
            <Label for="coordinator_name">Coordenador</Label>
            <Input
                id="coordinator_name"
                name="coordinator_name"
                :default-value="course?.coordinator_name ?? undefined"
                placeholder="Nome do coordenador"
            />
            <InputError :message="errors.coordinator_name" />
        </div>

        <div class="grid gap-2">
            <Label for="total_value">Valor total (R$)</Label>
            <Input
                id="total_value"
                type="number"
                step="0.01"
                min="0"
                name="total_value"
                :default-value="course?.total_value"
                required
            />
            <p class="text-sm text-muted-foreground">
                Base de cálculo para cobrança à vista.
            </p>
            <InputError :message="errors.total_value" />
        </div>

        <div class="grid gap-2">
            <Label for="certification_percentage"
                >Percentual por certificado (%)</Label
            >
            <Input
                id="certification_percentage"
                type="number"
                step="0.01"
                min="0"
                max="100"
                name="certification_percentage"
                :default-value="course?.certification_percentage"
                required
            />
            <InputError :message="errors.certification_percentage" />
        </div>
    </div>
</template>
