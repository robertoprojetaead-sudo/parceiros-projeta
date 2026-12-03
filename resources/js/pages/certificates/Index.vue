<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Eye, Pencil } from '@lucide/vue';
import { computed, ref } from 'vue';
import ActionTooltip from '@/components/ActionTooltip.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate } from '@/lib/utils';
import { create, edit, index } from '@/routes/certificates';
import type {
    Certificate,
    CertificateStatus,
    Paginated,
    SchoolClassOption,
} from '@/types';

const props = defineProps<{
    certificates: Paginated<Certificate>;
    filters: {
        q: string;
        school_class_id: number | null;
        status: string | null;
    };
    schoolClasses: SchoolClassOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Certificados', href: index() }],
    },
});

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('certificates.manage'),
);

const search = ref(props.filters.q);
const classFilter = ref(props.filters.school_class_id?.toString() ?? 'all');
const statusFilter = ref(props.filters.status ?? 'all');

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

function applyFilters() {
    router.get(
        index().url,
        {
            q: search.value || undefined,
            school_class_id:
                classFilter.value === 'all' ? undefined : classFilter.value,
            status:
                statusFilter.value === 'all' ? undefined : statusFilter.value,
        },
        { preserveState: true, replace: true },
    );
}

function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}
</script>

<template>
    <Head title="Certificados" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                title="Certificados"
                description="Solicitações e emissões de certificados por matrícula."
            />
            <Button v-if="canManage" as-child>
                <Link :href="create()">Solicitar certificado</Link>
            </Button>
        </div>

        <form
            class="flex flex-col gap-2 sm:flex-row sm:items-center"
            @submit.prevent="applyFilters"
        >
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar por nome do aluno"
                class="sm:max-w-sm"
            />
            <Select v-model="classFilter" @update:model-value="applyFilters">
                <SelectTrigger class="sm:w-48">
                    <SelectValue placeholder="Todas as turmas" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todas as turmas</SelectItem>
                    <SelectItem
                        v-for="schoolClass in schoolClasses"
                        :key="schoolClass.id"
                        :value="schoolClass.id.toString()"
                    >
                        {{ schoolClass.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <Select v-model="statusFilter" @update:model-value="applyFilters">
                <SelectTrigger class="sm:w-40">
                    <SelectValue placeholder="Todos os status" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todos os status</SelectItem>
                    <SelectItem value="requested">Solicitado</SelectItem>
                    <SelectItem value="issued">Emitido</SelectItem>
                    <SelectItem value="cancelled">Cancelado</SelectItem>
                </SelectContent>
            </Select>
            <Button type="submit" variant="secondary">Buscar</Button>
        </form>

        <Card v-if="certificates.data.length === 0">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <p class="text-lg font-medium">Nenhum certificado encontrado</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        filters.q || filters.school_class_id || filters.status
                            ? 'Nenhum certificado corresponde a esse filtro.'
                            : 'Solicite o primeiro certificado para começar.'
                    }}
                </p>
                <Button v-if="canManage" as-child class="mt-2">
                    <Link :href="create()">Solicitar certificado</Link>
                </Button>
            </CardContent>
        </Card>

        <template v-else>
            <div class="hidden overflow-x-auto lg:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Aluno</TableHead>
                            <TableHead>Turma</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Solicitado em</TableHead>
                            <TableHead>Emitido em</TableHead>
                            <TableHead class="text-right">Ações</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="certificate in certificates.data"
                            :key="certificate.id"
                        >
                            <TableCell class="font-medium">
                                {{ certificate.enrollment?.student?.full_name }}
                            </TableCell>
                            <TableCell>
                                {{ certificate.enrollment?.school_class?.name }}
                            </TableCell>
                            <TableCell>
                                <Badge
                                    :variant="
                                        statusVariants[certificate.status]
                                    "
                                >
                                    {{ statusLabels[certificate.status] }}
                                </Badge>
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatDate(certificate.requested_at) }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatDate(certificate.issued_at) }}
                            </TableCell>
                            <TableCell class="text-right">
                                <ActionTooltip
                                    :label="canManage ? 'Gerenciar' : 'Ver'"
                                >
                                    <Button
                                        variant="outline"
                                        size="icon-sm"
                                        as-child
                                    >
                                        <Link :href="edit(certificate)">
                                            <component
                                                :is="canManage ? Pencil : Eye"
                                                class="size-4"
                                            />
                                            <span class="sr-only">{{
                                                canManage ? 'Gerenciar' : 'Ver'
                                            }}</span>
                                        </Link>
                                    </Button>
                                </ActionTooltip>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <div class="grid gap-3 lg:hidden">
                <Card
                    v-for="certificate in certificates.data"
                    :key="certificate.id"
                >
                    <CardContent class="flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-medium">
                                    {{
                                        certificate.enrollment?.student
                                            ?.full_name
                                    }}
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    {{
                                        certificate.enrollment?.school_class
                                            ?.name
                                    }}
                                </div>
                            </div>
                            <Badge
                                :variant="statusVariants[certificate.status]"
                            >
                                {{ statusLabels[certificate.status] }}
                            </Badge>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">Solicitado em</dt>
                            <dd class="text-right tabular-nums">
                                {{ formatDate(certificate.requested_at) }}
                            </dd>
                            <dt class="text-muted-foreground">Emitido em</dt>
                            <dd class="text-right tabular-nums">
                                {{ formatDate(certificate.issued_at) }}
                            </dd>
                        </dl>
                        <div class="flex justify-end gap-2">
                            <ActionTooltip
                                :label="canManage ? 'Gerenciar' : 'Ver'"
                            >
                                <Button
                                    variant="outline"
                                    size="icon-sm"
                                    as-child
                                >
                                    <Link :href="edit(certificate)">
                                        <component
                                            :is="canManage ? Pencil : Eye"
                                            class="size-4"
                                        />
                                        <span class="sr-only">{{
                                            canManage ? 'Gerenciar' : 'Ver'
                                        }}</span>
                                    </Link>
                                </Button>
                            </ActionTooltip>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div
                v-if="certificates.links.length > 3"
                class="flex flex-wrap items-center justify-center gap-1"
            >
                <template v-for="(link, i) in certificates.links" :key="i">
                    <span
                        v-if="link.url === null"
                        class="px-3 py-1.5 text-sm text-muted-foreground"
                    >
                        {{ paginationLabel(link.label) }}
                    </span>
                    <Link
                        v-else
                        :href="link.url"
                        preserve-scroll
                        preserve-state
                        class="rounded-md px-3 py-1.5 text-sm"
                        :class="
                            link.active
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-accent'
                        "
                    >
                        {{ paginationLabel(link.label) }}
                    </Link>
                </template>
            </div>
        </template>
    </div>
</template>
