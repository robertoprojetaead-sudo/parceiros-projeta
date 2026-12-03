<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { FileDown, FileSpreadsheet, SlidersHorizontal } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
import { formatCurrency } from '@/lib/utils';
import { edit } from '@/routes/charges';
import { exportMethod as exportReport, index } from '@/routes/reports';
import type { Paginated, PartnerOption } from '@/types';

type ReportStatus = 'paid' | 'open' | 'held';

type ReportRow = {
    charge_id: number;
    competence: string | null;
    partner: string;
    type: string;
    status: ReportStatus;
    status_label: string;
    due_date: string | null;
    course: string;
    school_class: string;
    student?: string;
    month?: string | null;
    is_final?: boolean;
    per_student_cents: number | null;
    active_count?: number;
    entries_count?: number | null;
    exits_count?: number | null;
    on_hold_exits_count?: number | null;
    installment_cents?: number;
    settlement_cents: number;
    amount_cents: number;
    paid_cents?: number;
    balance_cents?: number;
};

type Filters = {
    partner_id: number | null;
    course_id: number | null;
    from: string | null;
    to: string | null;
    status: ReportStatus | null;
    tab: 'classes' | 'students';
};

const props = defineProps<{
    filters: Filters;
    rows: Paginated<ReportRow>;
    totals: {
        charges: number;
        amount_cents: number;
        paid_cents: number;
        open_cents: number;
        held_count: number;
        active_count: number;
    };
    truncated: boolean;
    partners: PartnerOption[];
    courses: { id: number; name: string; partner_id: number }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Relatórios', href: index() }],
    },
});

const partnerFilter = ref(props.filters.partner_id?.toString() ?? 'all');
const courseFilter = ref(props.filters.course_id?.toString() ?? 'all');
const statusFilter = ref(props.filters.status ?? 'all');
const fromFilter = ref(props.filters.from ?? '');
const toFilter = ref(props.filters.to ?? '');
const showFilters = ref(false);

const courseOptions = computed(() =>
    partnerFilter.value === 'all'
        ? props.courses
        : props.courses.filter(
              (course) => course.partner_id.toString() === partnerFilter.value,
          ),
);

const statusVariants: Record<
    ReportStatus,
    'outline' | 'default' | 'destructive'
> = {
    open: 'outline',
    paid: 'default',
    held: 'destructive',
};

const isStudents = computed(() => props.filters.tab === 'students');

function query(tab: Filters['tab'] = props.filters.tab) {
    return {
        partner_id:
            partnerFilter.value === 'all' ? undefined : partnerFilter.value,
        course_id:
            courseFilter.value === 'all' ? undefined : courseFilter.value,
        status: statusFilter.value === 'all' ? undefined : statusFilter.value,
        from: fromFilter.value || undefined,
        to: toFilter.value || undefined,
        tab: tab === 'classes' ? undefined : tab,
    };
}

function applyFilters(tab: Filters['tab'] = props.filters.tab) {
    router.get(index().url, query(tab), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function onPartnerChange() {
    if (
        courseFilter.value !== 'all' &&
        !courseOptions.value.some(
            (course) => course.id.toString() === courseFilter.value,
        )
    ) {
        courseFilter.value = 'all';
    }

    applyFilters();
}

function clearFilters() {
    partnerFilter.value = 'all';
    courseFilter.value = 'all';
    statusFilter.value = 'all';
    fromFilter.value = '';
    toFilter.value = '';
    applyFilters();
}

const exportUrl = (format: 'csv' | 'pdf') =>
    exportReport({ query: { ...query(), format } }).url;

const hasFilters = computed(
    () =>
        !!(
            props.filters.partner_id ||
            props.filters.course_id ||
            props.filters.status ||
            props.filters.from ||
            props.filters.to
        ),
);

const money = (cents: number | null | undefined) =>
    cents === null || cents === undefined ? '—' : formatCurrency(cents / 100);

function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}
</script>

<template>
    <Head title="Relatórios" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <Heading
                title="Relatórios"
                description="Cobranças por turma ou por aluno, com valor por aluno, parcela, acerto e saldo."
            />
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline" size="sm">
                    <a :href="exportUrl('csv')">
                        <FileSpreadsheet />
                        Exportar CSV
                    </a>
                </Button>
                <Button as-child variant="outline" size="sm">
                    <a :href="exportUrl('pdf')">
                        <FileDown />
                        Exportar PDF
                    </a>
                </Button>
            </div>
        </div>

        <Button
            variant="outline"
            class="justify-between sm:hidden"
            :aria-expanded="showFilters"
            @click="showFilters = !showFilters"
        >
            <span class="flex items-center gap-2">
                <SlidersHorizontal class="size-4" />
                Filtros
            </span>
            <Badge v-if="hasFilters" variant="secondary">ativos</Badge>
        </Button>

        <form
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6 lg:items-end"
            :class="showFilters ? 'grid' : 'hidden sm:grid'"
            @submit.prevent="applyFilters()"
        >
            <div class="grid gap-1.5 lg:col-span-2">
                <Label for="filter-partner">Instituição</Label>
                <Select
                    v-model="partnerFilter"
                    @update:model-value="onPartnerChange"
                >
                    <SelectTrigger id="filter-partner" class="w-full">
                        <SelectValue placeholder="Todas" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todas</SelectItem>
                        <SelectItem
                            v-for="partner in partners"
                            :key="partner.id"
                            :value="partner.id.toString()"
                        >
                            {{ partner.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid gap-1.5 lg:col-span-2">
                <Label for="filter-course">Curso</Label>
                <Select
                    v-model="courseFilter"
                    @update:model-value="applyFilters()"
                >
                    <SelectTrigger id="filter-course" class="w-full">
                        <SelectValue placeholder="Todos" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos</SelectItem>
                        <SelectItem
                            v-for="course in courseOptions"
                            :key="course.id"
                            :value="course.id.toString()"
                        >
                            {{ course.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="grid gap-1.5">
                <Label for="filter-from">Competência de</Label>
                <Input
                    id="filter-from"
                    v-model="fromFilter"
                    type="month"
                    @change="applyFilters()"
                />
            </div>
            <div class="grid gap-1.5">
                <Label for="filter-to">até</Label>
                <Input
                    id="filter-to"
                    v-model="toFilter"
                    type="month"
                    @change="applyFilters()"
                />
            </div>
            <div class="grid gap-1.5 lg:col-span-2">
                <Label for="filter-status">Situação</Label>
                <Select
                    v-model="statusFilter"
                    @update:model-value="applyFilters()"
                >
                    <SelectTrigger id="filter-status" class="w-full">
                        <SelectValue placeholder="Todas" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todas</SelectItem>
                        <SelectItem value="open">Em aberto</SelectItem>
                        <SelectItem value="paid">Paga</SelectItem>
                        <SelectItem value="held">Retido</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="flex gap-2 lg:col-span-4 lg:justify-end">
                <Button
                    v-if="hasFilters"
                    type="button"
                    variant="ghost"
                    @click="clearFilters"
                >
                    Limpar filtros
                </Button>
            </div>
        </form>

        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            <Card class="py-4">
                <CardContent class="px-4">
                    <dt class="text-xs text-muted-foreground">Cobranças</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ totals.charges }}
                    </dd>
                </CardContent>
            </Card>
            <Card class="py-4">
                <CardContent class="px-4">
                    <dt class="text-xs text-muted-foreground">Total cobrado</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ money(totals.amount_cents) }}
                    </dd>
                </CardContent>
            </Card>
            <Card class="py-4">
                <CardContent class="px-4">
                    <dt class="text-xs text-muted-foreground">Pago</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ money(totals.paid_cents) }}
                    </dd>
                </CardContent>
            </Card>
            <Card class="py-4">
                <CardContent class="px-4">
                    <dt class="text-xs text-muted-foreground">Em aberto</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ money(totals.open_cents) }}
                    </dd>
                </CardContent>
            </Card>
            <Card class="col-span-2 py-4 lg:col-span-1">
                <CardContent class="px-4">
                    <dt class="text-xs text-muted-foreground">
                        Boletos retidos
                    </dt>
                    <dd
                        class="text-lg font-semibold tabular-nums"
                        :class="
                            totals.held_count > 0
                                ? 'text-red-700 dark:text-red-400'
                                : ''
                        "
                    >
                        {{ totals.held_count }}
                    </dd>
                </CardContent>
            </Card>
        </dl>

        <div
            class="inline-flex w-full rounded-lg border p-1 sm:w-auto sm:self-start"
            role="tablist"
        >
            <button
                type="button"
                role="tab"
                :aria-selected="!isStudents"
                class="flex-1 rounded-md px-4 py-1.5 text-sm font-medium sm:flex-none"
                :class="
                    !isStudents
                        ? 'bg-primary text-primary-foreground'
                        : 'text-muted-foreground hover:bg-accent'
                "
                @click="applyFilters('classes')"
            >
                Por turma
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="isStudents"
                class="flex-1 rounded-md px-4 py-1.5 text-sm font-medium sm:flex-none"
                :class="
                    isStudents
                        ? 'bg-primary text-primary-foreground'
                        : 'text-muted-foreground hover:bg-accent'
                "
                @click="applyFilters('students')"
            >
                Por aluno
            </button>
        </div>

        <p v-if="truncated" class="text-sm text-muted-foreground">
            A consulta atingiu o limite de cobranças. Refine o filtro para ver
            tudo.
        </p>

        <Card v-if="rows.data.length === 0">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <p class="text-lg font-medium">Nenhuma cobrança encontrada</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        hasFilters
                            ? 'Nenhuma cobrança corresponde a esse filtro.'
                            : 'As cobranças aparecem aqui depois do primeiro fechamento de competência ou cobrança gerada.'
                    }}
                </p>
            </CardContent>
        </Card>

        <template v-else>
            <div class="hidden overflow-x-auto lg:block">
                <Table v-if="!isStudents">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Comp.</TableHead>
                            <TableHead>Instituição</TableHead>
                            <TableHead>Curso / turma</TableHead>
                            <TableHead class="text-right">Mês</TableHead>
                            <TableHead class="text-right">Por aluno</TableHead>
                            <TableHead class="text-right">Ativos</TableHead>
                            <TableHead class="text-right">Entr.</TableHead>
                            <TableHead class="text-right">Saídas</TableHead>
                            <TableHead class="text-right">Parcela</TableHead>
                            <TableHead class="text-right">Acerto</TableHead>
                            <TableHead class="text-right">Total</TableHead>
                            <TableHead>Situação</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="(row, i) in rows.data"
                            :key="`${row.charge_id}-${i}`"
                        >
                            <TableCell class="tabular-nums">
                                <Link
                                    :href="edit(row.charge_id)"
                                    class="underline-offset-4 hover:underline"
                                >
                                    {{ row.competence }}
                                </Link>
                            </TableCell>
                            <TableCell
                                class="max-w-48 font-medium whitespace-normal"
                            >
                                {{ row.partner }}
                            </TableCell>
                            <TableCell class="max-w-52 whitespace-normal">
                                {{ row.course }}
                                <div class="text-xs text-muted-foreground">
                                    {{ row.school_class }} · {{ row.type }}
                                </div>
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ row.month ?? '—' }}
                                <Badge
                                    v-if="row.is_final"
                                    variant="secondary"
                                    class="ml-1"
                                    >último</Badge
                                >
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(row.per_student_cents) }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ row.active_count }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ row.entries_count ?? '—' }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ row.exits_count ?? '—' }}
                                <div
                                    v-if="row.on_hold_exits_count"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ row.on_hold_exits_count }} tranc.
                                </div>
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(row.installment_cents) }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(row.settlement_cents) }}
                            </TableCell>
                            <TableCell
                                class="text-right font-medium tabular-nums"
                            >
                                {{ money(row.amount_cents) }}
                            </TableCell>
                            <TableCell>
                                <Badge :variant="statusVariants[row.status]">
                                    {{ row.status_label }}
                                </Badge>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>

                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Comp.</TableHead>
                            <TableHead>Aluno</TableHead>
                            <TableHead>Instituição</TableHead>
                            <TableHead>Curso / turma</TableHead>
                            <TableHead class="text-right">Por aluno</TableHead>
                            <TableHead class="text-right"
                                >Esta cobrança</TableHead
                            >
                            <TableHead class="text-right">Acerto</TableHead>
                            <TableHead class="text-right">Pago</TableHead>
                            <TableHead class="text-right">Saldo</TableHead>
                            <TableHead>Situação</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="(row, i) in rows.data"
                            :key="`${row.charge_id}-${i}`"
                        >
                            <TableCell class="tabular-nums">
                                <Link
                                    :href="edit(row.charge_id)"
                                    class="underline-offset-4 hover:underline"
                                >
                                    {{ row.competence }}
                                </Link>
                            </TableCell>
                            <TableCell
                                class="max-w-48 font-medium whitespace-normal"
                            >
                                {{ row.student }}
                            </TableCell>
                            <TableCell class="max-w-48 whitespace-normal">
                                {{ row.partner }}
                            </TableCell>
                            <TableCell class="max-w-52 whitespace-normal">
                                {{ row.course }}
                                <div class="text-xs text-muted-foreground">
                                    {{ row.school_class }}
                                </div>
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(row.per_student_cents) }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(row.amount_cents) }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(row.settlement_cents) }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(row.paid_cents) }}
                            </TableCell>
                            <TableCell
                                class="text-right font-medium tabular-nums"
                            >
                                {{ money(row.balance_cents) }}
                            </TableCell>
                            <TableCell>
                                <Badge :variant="statusVariants[row.status]">
                                    {{ row.status_label }}
                                </Badge>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <div class="grid gap-3 lg:hidden">
                <Card
                    v-for="(row, i) in rows.data"
                    :key="`${row.charge_id}-${i}`"
                >
                    <CardContent class="flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-medium break-words">
                                    {{ isStudents ? row.student : row.partner }}
                                </div>
                                <div
                                    class="text-sm break-words text-muted-foreground"
                                >
                                    <template v-if="isStudents"
                                        >{{ row.partner }} ·
                                    </template>
                                    {{ row.course }} · {{ row.school_class }}
                                </div>
                            </div>
                            <Badge
                                :variant="statusVariants[row.status]"
                                class="shrink-0"
                            >
                                {{ row.status_label }}
                            </Badge>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">Competência</dt>
                            <dd class="text-right tabular-nums">
                                {{ row.competence }}
                            </dd>
                            <dt class="text-muted-foreground">
                                Valor por aluno
                            </dt>
                            <dd class="text-right tabular-nums">
                                {{ money(row.per_student_cents) }}
                            </dd>
                            <template v-if="!isStudents">
                                <dt class="text-muted-foreground">Mês</dt>
                                <dd class="text-right tabular-nums">
                                    {{ row.month ?? '—' }}
                                    <span v-if="row.is_final">(último)</span>
                                </dd>
                                <dt class="text-muted-foreground">
                                    Ativos / entradas / saídas
                                </dt>
                                <dd class="text-right tabular-nums">
                                    {{ row.active_count }} /
                                    {{ row.entries_count ?? '—' }} /
                                    {{ row.exits_count ?? '—' }}
                                </dd>
                                <template v-if="row.on_hold_exits_count">
                                    <dt class="text-muted-foreground">
                                        Trancados no mês
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{ row.on_hold_exits_count }}
                                    </dd>
                                </template>
                                <dt class="text-muted-foreground">Parcela</dt>
                                <dd class="text-right tabular-nums">
                                    {{ money(row.installment_cents) }}
                                </dd>
                            </template>
                            <template v-else>
                                <dt class="text-muted-foreground">
                                    Esta cobrança
                                </dt>
                                <dd class="text-right tabular-nums">
                                    {{ money(row.amount_cents) }}
                                </dd>
                                <dt class="text-muted-foreground">Pago</dt>
                                <dd class="text-right tabular-nums">
                                    {{ money(row.paid_cents) }}
                                </dd>
                            </template>
                            <dt class="text-muted-foreground">Acerto</dt>
                            <dd class="text-right tabular-nums">
                                {{ money(row.settlement_cents) }}
                            </dd>
                            <dt class="font-medium">
                                {{ isStudents ? 'Saldo' : 'Total' }}
                            </dt>
                            <dd class="text-right font-medium tabular-nums">
                                {{
                                    money(
                                        isStudents
                                            ? row.balance_cents
                                            : row.amount_cents,
                                    )
                                }}
                            </dd>
                        </dl>
                        <Button
                            as-child
                            variant="outline"
                            size="sm"
                            class="self-end"
                        >
                            <Link :href="edit(row.charge_id)"
                                >Ver cobrança</Link
                            >
                        </Button>
                    </CardContent>
                </Card>
            </div>

            <div
                v-if="rows.links.length > 3"
                class="flex flex-wrap items-center justify-center gap-1"
            >
                <template v-for="(link, i) in rows.links" :key="i">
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
