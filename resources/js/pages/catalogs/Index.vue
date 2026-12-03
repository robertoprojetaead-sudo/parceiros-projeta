<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import BillingModalityController from '@/actions/App/Http/Controllers/BillingModalityController';
import CourseTypeController from '@/actions/App/Http/Controllers/CourseTypeController';
import SegmentController from '@/actions/App/Http/Controllers/SegmentController';
import CatalogSection from '@/components/catalogs/CatalogSection.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/catalogs';
import type { BillingModality, CourseType, Segment } from '@/types';

defineProps<{
    courseTypes: CourseType[];
    billingModalities: BillingModality[];
    segments: Segment[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Catálogos', href: index() }],
    },
});

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('courses.manage'),
);
const canManageSegments = computed(() =>
    page.props.auth.permissions.includes('partners.manage'),
);
</script>

<template>
    <Head title="Catálogos" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Catálogos"
            description="Tipos de curso, modalidades de cobrança e segmentos de parceiro são catálogos abertos — novos valores podem ser cadastrados sem alterar o sistema."
        />

        <div class="grid gap-6 lg:grid-cols-2">
            <CatalogSection
                title="Tipos de curso"
                description="Ex.: curso livre, pós-graduação."
                :items="courseTypes"
                :can-manage="canManage"
                empty-label="Nenhum tipo de curso cadastrado."
                add-label="Novo tipo de curso"
                :store-form="CourseTypeController.store.form"
                :update-form="
                    (id: number) => CourseTypeController.update.form(id)
                "
                :destroy-form="
                    (id: number) => CourseTypeController.destroy.form(id)
                "
            />

            <CatalogSection
                title="Modalidades de cobrança"
                description="Ex.: à vista, mensal."
                :items="billingModalities"
                :can-manage="canManage"
                empty-label="Nenhuma modalidade de cobrança cadastrada."
                add-label="Nova modalidade de cobrança"
                :store-form="BillingModalityController.store.form"
                :update-form="
                    (id: number) => BillingModalityController.update.form(id)
                "
                :destroy-form="
                    (id: number) => BillingModalityController.destroy.form(id)
                "
            >
                <template #extra-fields="{ item, errors }">
                    <div class="grid w-40 shrink-0 gap-2">
                        <Label :for="`charge-type-${item?.id ?? 'new'}`"
                            >Tipo de cobrança</Label
                        >
                        <Select
                            name="charge_type"
                            :default-value="item?.charge_type ?? undefined"
                        >
                            <SelectTrigger
                                :id="`charge-type-${item?.id ?? 'new'}`"
                                class="w-full"
                            >
                                <SelectValue placeholder="Selecione" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="single">Única</SelectItem>
                                <SelectItem value="monthly">Mensal</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.charge_type" />
                    </div>
                </template>
            </CatalogSection>

            <CatalogSection
                title="Segmentos"
                description="Ramo de atuação do parceiro — ex.: odonto, estética."
                :items="segments"
                :can-manage="canManageSegments"
                empty-label="Nenhum segmento cadastrado."
                add-label="Novo segmento"
                count-key="partners_count"
                count-label="parceiro(s)"
                delete-disabled-label="Em uso por um ou mais parceiros."
                :store-form="SegmentController.store.form"
                :update-form="(id: number) => SegmentController.update.form(id)"
                :destroy-form="
                    (id: number) => SegmentController.destroy.form(id)
                "
            />
        </div>
    </div>
</template>
