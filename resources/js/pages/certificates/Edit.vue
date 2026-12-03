<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CertificateController from '@/actions/App/Http/Controllers/CertificateController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatDate } from '@/lib/utils';
import { download, index } from '@/routes/certificates';
import type { Certificate, CertificateStatus } from '@/types';

defineProps<{
    certificate: Certificate;
    hasCharge: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Certificados', href: index() },
            { title: 'Detalhes do certificado', href: '' },
        ],
    },
});

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('certificates.manage'),
);

const statusLabels: Record<CertificateStatus, string> = {
    requested: 'Solicitado',
    issued: 'Emitido',
    cancelled: 'Cancelado',
};

const statusVariants: Record<
    CertificateStatus,
    'outline' | 'default' | 'secondary'
> = {
    requested: 'outline',
    issued: 'default',
    cancelled: 'secondary',
};
</script>

<template>
    <Head title="Detalhes do certificado" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                :title="
                    certificate.enrollment?.student?.full_name ?? 'Certificado'
                "
                :description="`${certificate.enrollment?.school_class?.course?.name ?? ''} — ${certificate.enrollment?.school_class?.name ?? ''}`"
            />
            <Badge :variant="statusVariants[certificate.status]">
                {{ statusLabels[certificate.status] }}
            </Badge>
        </div>

        <div class="grid max-w-md gap-3 rounded-lg border p-4 text-sm">
            <div class="flex justify-between">
                <span class="text-muted-foreground">Parceiro</span>
                <span>{{
                    certificate.enrollment?.school_class?.course?.partner?.name
                }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-muted-foreground">Solicitado em</span>
                <span>{{ formatDate(certificate.requested_at) }}</span>
            </div>
            <template v-if="certificate.status === 'issued'">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Emitido em</span>
                    <span>{{ formatDate(certificate.issued_at) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Nome no PDF</span>
                    <span>{{ certificate.student_name_snapshot }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Curso no PDF</span>
                    <span>{{ certificate.course_name_snapshot }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Carga horária</span>
                    <span>{{ certificate.workload_hours_snapshot }}h</span>
                </div>
                <div
                    v-if="certificate.coordinator_name_snapshot"
                    class="flex justify-between"
                >
                    <span class="text-muted-foreground">Coordenador</span>
                    <span>{{ certificate.coordinator_name_snapshot }}</span>
                </div>
            </template>
        </div>

        <div v-if="canManage" class="flex flex-wrap items-center gap-3">
            <Form
                v-if="certificate.status === 'requested'"
                v-bind="CertificateController.issue.form(certificate)"
                v-slot="{ processing }"
            >
                <Button type="submit" :disabled="processing">
                    Emitir certificado
                </Button>
            </Form>

            <Button
                v-if="certificate.status === 'issued'"
                as-child
                variant="outline"
            >
                <a :href="download(certificate).url">Baixar PDF</a>
            </Button>

            <Dialog v-if="certificate.status !== 'cancelled'">
                <DialogTrigger as-child>
                    <Button variant="destructive">Cancelar certificado</Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancelar este certificado?</DialogTitle>
                        <DialogDescription>
                            O status ficará marcado como cancelado. Esta ação
                            não pode ser desfeita.
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        v-bind="CertificateController.cancel.form(certificate)"
                        v-slot="{ processing }"
                    >
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button variant="secondary">Voltar</Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                            >
                                Cancelar certificado
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>

        <div v-if="canManage" class="max-w-md border-t pt-6">
            <Heading
                variant="small"
                title="Excluir certificado"
                description="Só é possível excluir um certificado sem cobrança vinculada."
            />
            <Dialog>
                <DialogTrigger as-child>
                    <Button variant="destructive" :disabled="hasCharge">
                        Excluir certificado
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Excluir este certificado?</DialogTitle>
                        <DialogDescription>
                            Esta ação não pode ser desfeita.
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        v-bind="CertificateController.destroy.form(certificate)"
                        v-slot="{ processing }"
                    >
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button variant="secondary">Cancelar</Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                            >
                                Excluir
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>

        <Link :href="index()" class="text-sm text-muted-foreground underline"
            >Voltar para certificados</Link
        >
    </div>
</template>
