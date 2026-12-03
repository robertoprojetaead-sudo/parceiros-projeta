<script setup lang="ts">
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import SegmentPicker from '@/components/partners/SegmentPicker.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatCnpj } from '@/lib/utils';
import type { Partner, Segment } from '@/types';

const props = defineProps<{
    partner?: Partner;
    segments: Segment[];
    errors: Partial<Record<string, string>>;
}>();

const selectedSegmentIds = ref<number[]>(
    props.partner?.segments?.map((segment) => segment.id) ?? [],
);
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2 sm:col-span-2">
            <Label for="name"
                >Nome fantasia <span class="text-destructive">*</span></Label
            >
            <Input
                id="name"
                name="name"
                :default-value="partner?.name"
                required
                placeholder="Nome do parceiro"
            />
            <InputError :message="errors.name" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="company_name"
                >Razão social <span class="text-destructive">*</span></Label
            >
            <Input
                id="company_name"
                name="company_name"
                :default-value="partner?.company_name"
                required
                placeholder="Razão social"
            />
            <InputError :message="errors.company_name" />
        </div>

        <div class="grid gap-2">
            <Label for="cnpj"
                >CNPJ <span class="text-destructive">*</span></Label
            >
            <Input
                id="cnpj"
                name="cnpj"
                :default-value="partner ? formatCnpj(partner.cnpj) : undefined"
                required
                placeholder="00.000.000/0000-00"
            />
            <InputError :message="errors.cnpj" />
        </div>

        <div class="grid gap-2">
            <Label for="status"
                >Status <span class="text-destructive">*</span></Label
            >
            <Select name="status" :default-value="partner?.status ?? 'active'">
                <SelectTrigger id="status" class="w-full">
                    <SelectValue placeholder="Selecione o status" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="active">Ativo</SelectItem>
                    <SelectItem value="inactive">Inativo</SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.status" />
        </div>

        <div class="grid gap-2">
            <Label for="email"
                >E-mail <span class="text-destructive">*</span></Label
            >
            <Input
                id="email"
                type="email"
                name="email"
                :default-value="partner?.email"
                required
                placeholder="contato@parceiro.com"
            />
            <InputError :message="errors.email" />
        </div>

        <div class="grid gap-2">
            <Label for="phone"
                >Telefone <span class="text-destructive">*</span></Label
            >
            <Input
                id="phone"
                name="phone"
                :default-value="partner?.phone ?? undefined"
                required
                placeholder="(00) 00000-0000"
            />
            <InputError :message="errors.phone" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="notify_email"
                >E-mail de cobrança
                <span class="text-destructive">*</span></Label
            >
            <Input
                id="notify_email"
                type="email"
                name="notify_email"
                :default-value="partner?.notify_email ?? undefined"
                required
                placeholder="financeiro@parceiro.com"
            />
            <InputError :message="errors.notify_email" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="segment_ids"
                >Segmentos <span class="text-destructive">*</span></Label
            >
            <SegmentPicker v-model="selectedSegmentIds" :segments="segments" />
            <p class="text-sm text-muted-foreground">
                Ramo de atuação do parceiro — pode selecionar mais de um.
            </p>
            <InputError :message="errors.segment_ids" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="description">Observações</Label>
            <Textarea
                id="description"
                name="description"
                :default-value="partner?.description ?? undefined"
                placeholder="Observações livres sobre o parceiro"
            />
            <InputError :message="errors.description" />
        </div>
    </div>
</template>
