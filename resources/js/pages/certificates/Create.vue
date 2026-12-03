<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import CertificateController from '@/actions/App/Http/Controllers/CertificateController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/certificates';
import type { EnrollmentOption } from '@/types';

defineProps<{
    enrollments: EnrollmentOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Certificados', href: index() },
            { title: 'Novo certificado', href: '' },
        ],
    },
});
</script>

<template>
    <Head title="Novo certificado" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Solicitar certificado"
            description="Selecione a matrícula para a qual o certificado será solicitado."
        />

        <Form
            v-bind="CertificateController.store.form()"
            v-slot="{ errors, processing }"
            class="flex max-w-md flex-col gap-6"
        >
            <div class="grid gap-2">
                <Label for="enrollment_id">Aluno / Turma</Label>
                <Select name="enrollment_id">
                    <SelectTrigger id="enrollment_id" class="w-full">
                        <SelectValue placeholder="Selecione a matrícula" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="enrollment in enrollments"
                            :key="enrollment.id"
                            :value="enrollment.id.toString()"
                        >
                            {{ enrollment.student?.full_name }} —
                            {{ enrollment.school_class?.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="errors.enrollment_id" />
                <p
                    v-if="enrollments.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Não há matrículas disponíveis — todas já possuem um
                    certificado solicitado ou emitido.
                </p>
            </div>

            <div class="flex items-center gap-3">
                <Button
                    type="submit"
                    :disabled="processing || enrollments.length === 0"
                >
                    <Spinner v-if="processing" />
                    Solicitar certificado
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
