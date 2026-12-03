<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { Eye, Pencil, Send } from '@lucide/vue';
import { computed, ref } from 'vue';
import ChargeController from '@/actions/App/Http/Controllers/ChargeController';
import ActionTooltip from '@/components/ActionTooltip.vue';
import HeldChargesAlert from '@/components/charges/HeldChargesAlert.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCurrency, formatDate, formatMonthYear } from '@/lib/utils';
import { edit, index } from '@/routes/charges';
import type {
    Charge,
    ChargeAsaasStatus,
    ChargeType,
    Paginated,
    PartnerOption,
} from '@/types';

const props = defineProps<{
    charges: Paginated<Charge>;
    filters: {
        partner_id: number | null;
        type: string | null;
        asaas_status: string | null;
    };
    partners: PartnerOption[];
    heldCharges: Charge[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Cobranças', href: index() }],
    },
});

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('charges.manage'),
);

const partnerFilter = ref(props.filters.partner_id?.toString() ?? 'all');
const typeFilter = ref(props.filters.type ?? 'all');
const statusFilter = ref(props.filters.asaas_status ?? 'all');

const typeLabels: Record<ChargeType, string> = {
    single: 'Única',
    monthly: 'Mensal',
};

const statusLabels: Record<ChargeAsaasStatus, string> = {
    pending: 'Pendente',
    paid: 'Paga',
    overdue: 'Vencida',
    cancelled: 'Cancelada',
};

const statusVariants: Record<
    ChargeAsaasStatus,
    'outline' | 'default' | 'secondary' | 'destructive'
> = {
    pending: 'outline',
    paid: 'default',
    overdue: 'destructive',
    cancelled: 'secondary',
};

function applyFilters() {
    router.get(
        index().url,
        {
            partner_id:
                partnerFilter.value === 'all' ? undefined : partnerFilter.value,
            type: typeFilter.value === 'all' ? undefined : typeFilter.value,
            asaas_status:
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
    <Head title="Cobranças" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Cobranças"
            description="Cobranças geradas no Asaas a partir de certificados emitidos e fechamentos de competência."
        />

        <HeldChargesAlert :charges="heldCharges" />

        <form
            class="flex flex-col gap-2 sm:flex-row sm:items-center"
            @submit.prevent="applyFilters"
        >
            <Select v-model="partnerFilter" @update:model-value="applyFilters">
                <SelectTrigger class="sm:w-56">
                    <SelectValue placeholder="Todos os parceiros" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todos os parceiros</SelectItem>
                    <SelectItem
                        v-for="partner in partners"
                        :key="partner.id"
                        :value="partner.id.toString()"
                    >
                        {{ partner.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <Select v-model="typeFilter" @update:model-value="applyFilters">
                <SelectTrigger class="sm:w-40">
                    <SelectValue placeholder="Todos os tipos" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todos os tipos</SelectItem>
                    <SelectItem value="single">Única</SelectItem>
                    <SelectItem value="monthly">Mensal</SelectItem>
                </SelectContent>
            </Select>
            <Select v-model="statusFilter" @update:model-value="applyFilters">
                <SelectTrigger class="sm:w-40">
                    <SelectValue placeholder="Todos os status" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todos os status</SelectItem>
                    <SelectItem value="pending">Pendente</SelectItem>
                    <SelectItem value="paid">Paga</SelectItem>
                    <SelectItem value="overdue">Vencida</SelectItem>
                    <SelectItem value="cancelled">Cancelada</SelectItem>
                </SelectContent>
            </Select>
        </form>

        <Card v-if="charges.data.length === 0">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <p class="text-lg font-medium">Nenhuma cobrança encontrada</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        filters.partner_id ||
                        filters.type ||
                        filters.asaas_status
                            ? 'Nenhuma cobrança corresponde a esse filtro.'
                            : 'Cobranças aparecem aqui quando geradas a partir de um certificado emitido ou do fechamento de competência de uma turma.'
                    }}
                </p>
            </CardContent>
        </Card>

        <template v-else>
            <div class="hidden overflow-x-auto lg:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Parceiro</TableHead>
                            <TableHead>Curso</TableHead>
                            <TableHead>Aluno</TableHead>
                            <TableHead>Tipo</TableHead>
                            <TableHead>Competência</TableHead>
                            <TableHead>Valor</TableHead>
                            <TableHead>Vencimento</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead class="text-right">Ações</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="charge in charges.data"
                            :key="charge.id"
                        >
                            <TableCell class="font-medium">
                                {{ charge.partner?.name }}
                            </TableCell>
                            <TableCell>{{ charge.course?.name }}</TableCell>
                            <TableCell>
                                {{
                                    charge.enrollment?.student?.full_name ?? '—'
                                }}
                            </TableCell>
                            <TableCell>{{ typeLabels[charge.type] }}</TableCell>
                            <TableCell class="capitalize tabular-nums">
                                {{
                                    charge.reference_month
                                        ? formatMonthYear(
                                              charge.reference_month,
                                          )
                                        : '—'
                                }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatCurrency(charge.charged_value) }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatDate(charge.due_date) }}
                            </TableCell>
                            <TableCell>
                                <Badge
                                    :variant="
                                        statusVariants[charge.asaas_status]
                                    "
                                >
                                    {{ statusLabels[charge.asaas_status] }}
                                </Badge>
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <ActionTooltip
                                        :label="canManage ? 'Gerenciar' : 'Ver'"
                                    >
                                        <Button
                                            variant="outline"
                                            size="icon-sm"
                                            as-child
                                        >
                                            <Link :href="edit(charge)">
                                                <component
                                                    :is="
                                                        canManage ? Pencil : Eye
                                                    "
                                                    class="size-4"
                                                />
                                                <span class="sr-only">{{
                                                    canManage
                                                        ? 'Gerenciar'
                                                        : 'Ver'
                                                }}</span>
                                            </Link>
                                        </Button>
                                    </ActionTooltip>
                                    <Form
                                        v-if="canManage"
                                        v-bind="
                                            ChargeController.resend.form(charge)
                                        "
                                        v-slot="{ processing }"
                                    >
                                        <ActionTooltip
                                            label="Reenviar ao parceiro"
                                        >
                                            <Button
                                                type="submit"
                                                variant="outline"
                                                size="icon-sm"
                                                :disabled="processing"
                                            >
                                                <Spinner v-if="processing" />
                                                <Send v-else class="size-4" />
                                                <span class="sr-only"
                                                    >Reenviar ao parceiro</span
                                                >
                                            </Button>
                                        </ActionTooltip>
                                    </Form>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <div class="grid gap-3 lg:hidden">
                <Card v-for="charge in charges.data" :key="charge.id">
                    <CardContent class="flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-medium">
                                    {{ charge.partner?.name }}
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    {{ charge.course?.name }}
                                </div>
                                <div
                                    v-if="charge.enrollment?.student"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ charge.enrollment.student.full_name }}
                                </div>
                            </div>
                            <Badge
                                :variant="statusVariants[charge.asaas_status]"
                            >
                                {{ statusLabels[charge.asaas_status] }}
                            </Badge>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">Tipo</dt>
                            <dd class="text-right">
                                {{ typeLabels[charge.type] }}
                            </dd>
                            <dt class="text-muted-foreground">Valor</dt>
                            <dd class="text-right tabular-nums">
                                {{ formatCurrency(charge.charged_value) }}
                            </dd>
                            <dt class="text-muted-foreground">Vencimento</dt>
                            <dd class="text-right tabular-nums">
                                {{ formatDate(charge.due_date) }}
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
                                    <Link :href="edit(charge)">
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
                            <Form
                                v-if="canManage"
                                v-bind="ChargeController.resend.form(charge)"
                                v-slot="{ processing }"
                            >
                                <ActionTooltip label="Reenviar ao parceiro">
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        size="icon-sm"
                                        :disabled="processing"
                                    >
                                        <Spinner v-if="processing" />
                                        <Send v-else class="size-4" />
                                        <span class="sr-only"
                                            >Reenviar ao parceiro</span
                                        >
                                    </Button>
                                </ActionTooltip>
                            </Form>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div
                v-if="charges.links.length > 3"
                class="flex flex-wrap items-center justify-center gap-1"
            >
                <template v-for="(link, i) in charges.links" :key="i">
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
