<script setup lang="ts">
import { Form, Head, router, usePage } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    Eye,
    FileText,
    Pencil,
    Receipt,
    RefreshCw,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CertificateController from '@/actions/App/Http/Controllers/CertificateController';
import ChargeController from '@/actions/App/Http/Controllers/ChargeController';
import EnrollmentController from '@/actions/App/Http/Controllers/EnrollmentController';
import SchoolClassController from '@/actions/App/Http/Controllers/SchoolClassController';
import ActionTooltip from '@/components/ActionTooltip.vue';
import EnrollmentStatusFields from '@/components/enrollments/EnrollmentStatusFields.vue';
import InputError from '@/components/InputError.vue';
import SchoolClassFields from '@/components/school-classes/SchoolClassFields.vue';
import StudentFields from '@/components/students/StudentFields.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
    Sheet,
    SheetClose,
    SheetContent,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    formatCurrency,
    formatDate,
    formatMonthYear,
    todayInputValue,
} from '@/lib/utils';
import { edit as editCertificate } from '@/routes/certificates';
import { edit as editCharge } from '@/routes/charges';
import { index } from '@/routes/classes';
import type {
    CertificateStatus,
    Charge,
    ChargeAsaasStatus,
    ChargeItem,
    CourseOption,
    Enrollment,
    EnrollmentStatus,
    SchoolClass,
    Student,
} from '@/types';

const props = defineProps<{
    schoolClass: SchoolClass;
    readyToComplete: boolean;
    studentOptions: Pick<Student, 'id' | 'full_name'>[];
    courses: CourseOption[];
    partnerMonthlyCharges: Charge[];
    paidUpEnrollmentIds: number[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Turmas', href: index() },
            { title: 'Detalhes da turma', href: '' },
        ],
    },
});

const page = usePage();
const canManageClasses = computed(() =>
    page.props.auth.permissions.includes('classes.manage'),
);
const canManageCharges = computed(() =>
    page.props.auth.permissions.includes('charges.manage'),
);
const canManageEnrollments = computed(() =>
    page.props.auth.permissions.includes('students.manage'),
);
const canManageCertificates = computed(() =>
    page.props.auth.permissions.includes('certificates.manage'),
);

const isMonthly = computed(
    () => props.schoolClass.course?.billing_modality?.charge_type === 'monthly',
);
const canCloseMonth = computed(() => canManageCharges.value && isMonthly.value);

const statusLabels: Record<SchoolClass['status'], string> = {
    planned: 'Planejada',
    in_progress: 'Em andamento',
    completed: 'Concluída',
};

const statusVariants: Record<
    SchoolClass['status'],
    'outline' | 'default' | 'secondary'
> = {
    planned: 'outline',
    in_progress: 'default',
    completed: 'secondary',
};

const enrollmentStatusLabels: Record<EnrollmentStatus, string> = {
    active: 'Ativa',
    graduating: 'Concluinte',
    dropped_out: 'Evadida',
    on_hold: 'Trancada',
};

const enrollmentStatusVariants: Record<
    EnrollmentStatus,
    'outline' | 'default' | 'secondary' | 'destructive'
> = {
    active: 'default',
    graduating: 'secondary',
    dropped_out: 'destructive',
    on_hold: 'outline',
};

const certificateStatusLabels: Record<CertificateStatus, string> = {
    requested: 'Solicitado',
    issued: 'Emitido',
    cancelled: 'Cancelado',
};

const certificateStatusVariants: Record<
    CertificateStatus,
    'outline' | 'default' | 'secondary'
> = {
    requested: 'outline',
    issued: 'default',
    cancelled: 'secondary',
};

const chargeStatusLabels: Record<ChargeAsaasStatus, string> = {
    pending: 'Pendente',
    paid: 'Paga',
    overdue: 'Vencida',
    cancelled: 'Cancelada',
};

const chargeStatusVariants: Record<
    ChargeAsaasStatus,
    'outline' | 'default' | 'secondary' | 'destructive'
> = {
    pending: 'outline',
    paid: 'default',
    overdue: 'destructive',
    cancelled: 'secondary',
};

function latestSingleCharge(enrollment: Enrollment): Charge | undefined {
    return [...(enrollment.charges ?? []), ...(enrollment.group_charges ?? [])]
        .filter((charge) => charge.type === 'single')
        .sort((a, b) => b.created_at.localeCompare(a.created_at))[0];
}

type MonthlyCompetence = {
    charge: Charge;
    /** Cobrança antiga, de antes do boleto único (só desta turma). */
    isLegacy: boolean;
    /** Linha desta turma no boleto da instituição (nula se ela não entrou). */
    classItem: ChargeItem | null;
};

/**
 * Competências fechadas: o boleto mensal é único por INSTITUIÇÃO e vale para
 * todas as turmas mensais dela, então aparecem todos os boletos da
 * instituição — com a parte desta turma quando ela entrou no boleto — além
 * das cobranças antigas por turma (antes da Fase 1).
 */
const monthlyCompetences = computed<MonthlyCompetence[]>(() =>
    [
        ...(props.schoolClass.charges ?? [])
            .filter((charge) => charge.type === 'monthly')
            .map((charge) => ({ charge, isLegacy: true, classItem: null })),
        ...props.partnerMonthlyCharges.map((charge) => ({
            charge,
            isLegacy: false,
            classItem: charge.items?.[0] ?? null,
        })),
    ].sort((a, b) =>
        (b.charge.reference_month ?? '').localeCompare(
            a.charge.reference_month ?? '',
        ),
    ),
);

function isChargeHeld(charge: Charge): boolean {
    return (
        !!charge.held_at &&
        !charge.released_at &&
        charge.asaas_status !== 'cancelled'
    );
}

function hasOpenSingleCharge(enrollment: Enrollment): boolean {
    const charge = latestSingleCharge(enrollment);

    return !!charge && charge.asaas_status !== 'cancelled';
}

function isChargeEligible(enrollment: Enrollment): boolean {
    return (
        canManageCharges.value &&
        !isMonthly.value &&
        enrollment.status === 'graduating' &&
        !hasOpenSingleCharge(enrollment)
    );
}

function isCertificateEligible(enrollment: Enrollment): boolean {
    return (
        canManageCertificates.value &&
        !enrollment.certificate &&
        (isMonthly.value
            ? props.paidUpEnrollmentIds.includes(enrollment.id)
            : latestSingleCharge(enrollment)?.asaas_status === 'paid')
    );
}

const canBulkAct = computed(
    () =>
        canManageEnrollments.value ||
        canManageCharges.value ||
        canManageCertificates.value,
);

/**
 * Cobrança paga e certificado já solicitado/emitido — o ciclo dessa
 * matrícula está fechado, nenhuma ação em massa se aplica mais a ela.
 */
function isBulkSelectionLocked(enrollment: Enrollment): boolean {
    return (
        latestSingleCharge(enrollment)?.asaas_status === 'paid' &&
        (enrollment.certificate?.status === 'requested' ||
            enrollment.certificate?.status === 'issued')
    );
}

const completeOpen = ref(false);
const editSheetOpen = ref(false);
const enrollSheetOpen = ref(false);
const enrollNewStudent = ref(false);
const editEnrollmentId = ref<number | null>(null);
const requestCertificateEnrollmentId = ref<number | null>(null);

function openEnroll() {
    enrollNewStudent.value = false;
    enrollSheetOpen.value = true;
}

const selectedIds = ref<Set<number>>(new Set());

const selectableEnrollments = computed(() =>
    (props.schoolClass.enrollments ?? []).filter(
        (enrollment) => !isBulkSelectionLocked(enrollment),
    ),
);

const allSelected = computed(
    () =>
        selectableEnrollments.value.length > 0 &&
        selectableEnrollments.value.every((enrollment) =>
            selectedIds.value.has(enrollment.id),
        ),
);

function toggleAll() {
    selectedIds.value = allSelected.value
        ? new Set()
        : new Set(
              selectableEnrollments.value.map((enrollment) => enrollment.id),
          );
}

function toggleOne(enrollmentId: number) {
    const next = new Set(selectedIds.value);

    if (next.has(enrollmentId)) {
        next.delete(enrollmentId);
    } else {
        next.add(enrollmentId);
    }

    selectedIds.value = next;
}

const selectedEnrollments = computed(() =>
    (props.schoolClass.enrollments ?? []).filter((enrollment) =>
        selectedIds.value.has(enrollment.id),
    ),
);

const canBulkGenerateCharge = computed(
    () => canManageCharges.value && !isMonthly.value,
);
const certificateEligibleSelected = computed(() =>
    selectedEnrollments.value.filter(isCertificateEligible),
);
const statusChangeEligibleSelected = computed(() =>
    canManageEnrollments.value ? selectedEnrollments.value : [],
);

const bulkChargeOpen = ref(false);
const bulkChargeAlertOpen = ref(false);
const bulkChargeAlertMessage = ref('');
const bulkCertificateOpen = ref(false);
const bulkStatusOpen = ref(false);
const bulkChargeProcessing = ref(false);
const bulkCertificateProcessing = ref(false);
const bulkStatusProcessing = ref(false);
const bulkStatusValue = ref<EnrollmentStatus | ''>('');
const bulkStatusDate = ref(todayInputValue());
const bulkStatusReason = ref('');

function chargeSelectionIssue(): string | null {
    const notGraduating = selectedEnrollments.value.some(
        (enrollment) => enrollment.status !== 'graduating',
    );

    if (notGraduating) {
        return 'Um ou mais alunos selecionados não estão com status Concluinte. Altere o status de todos os selecionados para Concluinte antes de gerar a cobrança.';
    }

    const alreadyCharged = selectedEnrollments.value.some(hasOpenSingleCharge);

    if (alreadyCharged) {
        return 'Um ou mais alunos selecionados já têm uma cobrança em aberto.';
    }

    return null;
}

function onBulkChargeClick() {
    const issue = chargeSelectionIssue();

    if (issue) {
        bulkChargeAlertMessage.value = issue;
        bulkChargeAlertOpen.value = true;

        return;
    }

    bulkChargeOpen.value = true;
}

function submitBulkCharge() {
    bulkChargeProcessing.value = true;

    router.post(
        ChargeController.generateBulk(props.schoolClass).url,
        {
            enrollment_ids: selectedEnrollments.value.map(
                (enrollment) => enrollment.id,
            ),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = new Set();
                bulkChargeOpen.value = false;
            },
            onFinish: () => {
                bulkChargeProcessing.value = false;
            },
        },
    );
}

function submitBulkCertificates() {
    bulkCertificateProcessing.value = true;

    router.post(
        CertificateController.storeBulk().url,
        {
            enrollment_ids: certificateEligibleSelected.value.map(
                (enrollment) => enrollment.id,
            ),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = new Set();
                bulkCertificateOpen.value = false;
            },
            onFinish: () => {
                bulkCertificateProcessing.value = false;
            },
        },
    );
}

function submitBulkStatus() {
    if (!bulkStatusValue.value) {
        return;
    }

    bulkStatusProcessing.value = true;

    router.post(
        EnrollmentController.updateStatusBulk(props.schoolClass).url,
        {
            enrollment_ids: statusChangeEligibleSelected.value.map(
                (enrollment) => enrollment.id,
            ),
            status: bulkStatusValue.value,
            status_effective_date: bulkStatusDate.value || null,
            status_reason: bulkStatusReason.value || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = new Set();
                bulkStatusOpen.value = false;
                bulkStatusValue.value = '';
                bulkStatusReason.value = '';
            },
            onFinish: () => {
                bulkStatusProcessing.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="schoolClass.name" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Card>
            <CardHeader
                class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
                <div>
                    <div class="flex items-center gap-2">
                        <CardTitle class="text-xl">{{
                            schoolClass.name
                        }}</CardTitle>
                        <Badge :variant="statusVariants[schoolClass.status]">
                            {{ statusLabels[schoolClass.status] }}
                        </Badge>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ schoolClass.course?.name }} ·
                        {{ schoolClass.course?.partner?.name }}
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Início {{ formatDate(schoolClass.start_date) }} ·
                        Término previsto
                        {{ formatDate(schoolClass.expected_end_date) }}
                        <template v-if="schoolClass.duration_months">
                            · Duração {{ schoolClass.duration_months }}
                            {{
                                schoolClass.duration_months === 1
                                    ? 'mês'
                                    : 'meses'
                            }}
                        </template>
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="canManageClasses"
                        variant="outline"
                        @click="editSheetOpen = true"
                    >
                        Editar turma
                    </Button>
                </div>
            </CardHeader>
        </Card>

        <Alert v-if="readyToComplete">
            <CircleCheck class="size-4" />
            <AlertTitle>Pronta para encerrar</AlertTitle>
            <AlertDescription
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <span
                    >Todos os certificados desta turma já foram emitidos.</span
                >
                <Button
                    v-if="canManageClasses"
                    variant="outline"
                    size="sm"
                    class="self-start sm:self-auto"
                    @click="completeOpen = true"
                >
                    Encerrar turma
                </Button>
            </AlertDescription>
        </Alert>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <Card :class="isMonthly ? 'lg:col-span-2' : 'lg:col-span-3'">
                <CardHeader
                    class="flex flex-row items-center justify-between gap-4"
                >
                    <CardTitle>Alunos matriculados</CardTitle>
                    <Button v-if="canManageEnrollments" @click="openEnroll">
                        Matricular aluno
                    </Button>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="(schoolClass.enrollments ?? []).length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Nenhum aluno matriculado nesta turma ainda.
                    </p>
                    <template v-else>
                        <div
                            v-if="selectedIds.size > 0"
                            class="mb-4 flex flex-wrap items-center gap-3 rounded-md border bg-muted/50 p-3"
                        >
                            <span class="text-sm font-medium">
                                {{ selectedIds.size }} selecionado(s)
                            </span>
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="
                                    statusChangeEligibleSelected.length === 0
                                "
                                @click="bulkStatusOpen = true"
                            >
                                Alterar status
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="!canBulkGenerateCharge"
                                @click="onBulkChargeClick"
                            >
                                Gerar cobrança
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="
                                    certificateEligibleSelected.length === 0
                                "
                                @click="bulkCertificateOpen = true"
                            >
                                Solicitar certificados
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                @click="selectedIds = new Set()"
                            >
                                Limpar seleção
                            </Button>
                        </div>
                        <div class="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead
                                            v-if="canBulkAct"
                                            class="w-10"
                                        >
                                            <Checkbox
                                                :model-value="allSelected"
                                                :disabled="
                                                    selectableEnrollments.length ===
                                                    0
                                                "
                                                aria-label="Selecionar todos"
                                                @update:model-value="toggleAll"
                                            />
                                        </TableHead>
                                        <TableHead>Aluno</TableHead>
                                        <TableHead>Matriculado em</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Cobrança</TableHead>
                                        <TableHead>Certificado</TableHead>
                                        <TableHead class="text-right"
                                            >Ações</TableHead
                                        >
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow
                                        v-for="enrollment in schoolClass.enrollments"
                                        :key="enrollment.id"
                                    >
                                        <TableCell v-if="canBulkAct">
                                            <ActionTooltip
                                                v-if="
                                                    isBulkSelectionLocked(
                                                        enrollment,
                                                    )
                                                "
                                                label="Cobrança paga e certificado já solicitado/emitido — nenhuma ação em massa disponível."
                                            >
                                                <Checkbox
                                                    disabled
                                                    :aria-label="`Selecionar ${enrollment.student?.full_name}`"
                                                />
                                            </ActionTooltip>
                                            <Checkbox
                                                v-else
                                                :model-value="
                                                    selectedIds.has(
                                                        enrollment.id,
                                                    )
                                                "
                                                :aria-label="`Selecionar ${enrollment.student?.full_name}`"
                                                @update:model-value="
                                                    toggleOne(enrollment.id)
                                                "
                                            />
                                        </TableCell>
                                        <TableCell class="font-medium">
                                            {{ enrollment.student?.full_name }}
                                        </TableCell>
                                        <TableCell class="tabular-nums">
                                            {{
                                                formatDate(
                                                    enrollment.enrollment_date,
                                                )
                                            }}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                :variant="
                                                    enrollmentStatusVariants[
                                                        enrollment.status
                                                    ]
                                                "
                                            >
                                                {{
                                                    enrollmentStatusLabels[
                                                        enrollment.status
                                                    ]
                                                }}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            <div
                                                v-if="!isMonthly"
                                                class="flex items-center gap-2"
                                            >
                                                <template
                                                    v-if="
                                                        latestSingleCharge(
                                                            enrollment,
                                                        )
                                                    "
                                                >
                                                    <Badge
                                                        :variant="
                                                            chargeStatusVariants[
                                                                latestSingleCharge(
                                                                    enrollment,
                                                                )!.asaas_status
                                                            ]
                                                        "
                                                    >
                                                        {{
                                                            chargeStatusLabels[
                                                                latestSingleCharge(
                                                                    enrollment,
                                                                )!.asaas_status
                                                            ]
                                                        }}
                                                    </Badge>
                                                    <ActionTooltip
                                                        v-if="
                                                            latestSingleCharge(
                                                                enrollment,
                                                            )!.boleto_url
                                                        "
                                                        label="Ver boleto"
                                                    >
                                                        <Button
                                                            as-child
                                                            variant="outline"
                                                            size="icon-sm"
                                                        >
                                                            <a
                                                                :href="
                                                                    latestSingleCharge(
                                                                        enrollment,
                                                                    )!
                                                                        .boleto_url!
                                                                "
                                                                target="_blank"
                                                                rel="noopener"
                                                            >
                                                                <FileText
                                                                    class="size-4"
                                                                />
                                                                <span
                                                                    class="sr-only"
                                                                    >Ver
                                                                    boleto</span
                                                                >
                                                            </a>
                                                        </Button>
                                                    </ActionTooltip>
                                                    <Form
                                                        v-if="
                                                            canManageCharges &&
                                                            [
                                                                'pending',
                                                                'overdue',
                                                            ].includes(
                                                                latestSingleCharge(
                                                                    enrollment,
                                                                )!.asaas_status,
                                                            )
                                                        "
                                                        v-bind="
                                                            ChargeController.refreshStatus.form(
                                                                latestSingleCharge(
                                                                    enrollment,
                                                                )!,
                                                            )
                                                        "
                                                        v-slot="{ processing }"
                                                    >
                                                        <ActionTooltip
                                                            label="Atualizar status"
                                                        >
                                                            <Button
                                                                type="submit"
                                                                variant="outline"
                                                                size="icon-sm"
                                                                :disabled="
                                                                    processing
                                                                "
                                                            >
                                                                <Spinner
                                                                    v-if="
                                                                        processing
                                                                    "
                                                                />
                                                                <RefreshCw
                                                                    v-else
                                                                    class="size-4"
                                                                />
                                                                <span
                                                                    class="sr-only"
                                                                    >Atualizar
                                                                    status</span
                                                                >
                                                            </Button>
                                                        </ActionTooltip>
                                                    </Form>
                                                </template>
                                                <Form
                                                    v-else-if="
                                                        isChargeEligible(
                                                            enrollment,
                                                        )
                                                    "
                                                    v-bind="
                                                        ChargeController.generateFromEnrollment.form(
                                                            enrollment,
                                                        )
                                                    "
                                                    v-slot="{ processing }"
                                                >
                                                    <ActionTooltip
                                                        label="Gerar cobrança"
                                                    >
                                                        <Button
                                                            type="submit"
                                                            variant="outline"
                                                            size="icon-sm"
                                                            :disabled="
                                                                processing
                                                            "
                                                        >
                                                            <Spinner
                                                                v-if="
                                                                    processing
                                                                "
                                                            />
                                                            <Receipt
                                                                v-else
                                                                class="size-4"
                                                            />
                                                            <span
                                                                class="sr-only"
                                                                >Gerar
                                                                cobrança</span
                                                            >
                                                        </Button>
                                                    </ActionTooltip>
                                                </Form>
                                                <span
                                                    v-else-if="canManageCharges"
                                                    class="text-sm text-muted-foreground"
                                                    >Aguardando aluno concluir
                                                    curso</span
                                                >
                                                <span v-else class="text-sm"
                                                    >—</span
                                                >
                                            </div>
                                            <span v-else class="text-sm"
                                                >—</span
                                            >
                                        </TableCell>
                                        <TableCell>
                                            <div
                                                class="flex items-center gap-2"
                                            >
                                                <Badge
                                                    v-if="
                                                        enrollment.certificate
                                                    "
                                                    :variant="
                                                        certificateStatusVariants[
                                                            enrollment
                                                                .certificate
                                                                .status
                                                        ]
                                                    "
                                                >
                                                    {{
                                                        certificateStatusLabels[
                                                            enrollment
                                                                .certificate
                                                                .status
                                                        ]
                                                    }}
                                                </Badge>
                                                <ActionTooltip
                                                    v-if="
                                                        enrollment.certificate
                                                    "
                                                    label="Ver certificado"
                                                >
                                                    <Button
                                                        as-child
                                                        variant="outline"
                                                        size="icon-sm"
                                                    >
                                                        <a
                                                            :href="
                                                                editCertificate(
                                                                    enrollment.certificate,
                                                                ).url
                                                            "
                                                        >
                                                            <Eye
                                                                class="size-4"
                                                            />
                                                            <span
                                                                class="sr-only"
                                                                >Ver
                                                                certificado</span
                                                            >
                                                        </a>
                                                    </Button>
                                                </ActionTooltip>
                                                <Dialog
                                                    v-else-if="
                                                        isCertificateEligible(
                                                            enrollment,
                                                        )
                                                    "
                                                    :open="
                                                        requestCertificateEnrollmentId ===
                                                        enrollment.id
                                                    "
                                                    @update:open="
                                                        (open) =>
                                                            (requestCertificateEnrollmentId =
                                                                open
                                                                    ? enrollment.id
                                                                    : null)
                                                    "
                                                >
                                                    <DialogTrigger as-child>
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            >Solicitar</Button
                                                        >
                                                    </DialogTrigger>
                                                    <DialogContent>
                                                        <DialogHeader>
                                                            <DialogTitle
                                                                >Solicitar
                                                                certificado</DialogTitle
                                                            >
                                                            <DialogDescription>
                                                                Solicitar
                                                                certificado para
                                                                {{
                                                                    enrollment
                                                                        .student
                                                                        ?.full_name
                                                                }}
                                                                nesta turma.
                                                            </DialogDescription>
                                                        </DialogHeader>
                                                        <Form
                                                            v-bind="
                                                                CertificateController.store.form()
                                                            "
                                                            v-slot="{
                                                                processing,
                                                            }"
                                                            @success="
                                                                requestCertificateEnrollmentId =
                                                                    null
                                                            "
                                                        >
                                                            <input
                                                                type="hidden"
                                                                name="enrollment_id"
                                                                :value="
                                                                    enrollment.id
                                                                "
                                                            />
                                                            <DialogFooter
                                                                class="gap-2"
                                                            >
                                                                <DialogClose
                                                                    as-child
                                                                >
                                                                    <Button
                                                                        variant="secondary"
                                                                        >Cancelar</Button
                                                                    >
                                                                </DialogClose>
                                                                <Button
                                                                    type="submit"
                                                                    :disabled="
                                                                        processing
                                                                    "
                                                                >
                                                                    <Spinner
                                                                        v-if="
                                                                            processing
                                                                        "
                                                                    />
                                                                    Solicitar
                                                                </Button>
                                                            </DialogFooter>
                                                        </Form>
                                                    </DialogContent>
                                                </Dialog>
                                                <span
                                                    v-else-if="
                                                        canManageCertificates
                                                    "
                                                    class="text-sm text-muted-foreground"
                                                    >Aguardando pagamento</span
                                                >
                                                <span v-else class="text-sm"
                                                    >—</span
                                                >
                                            </div>
                                        </TableCell>
                                        <TableCell class="text-right">
                                            <div
                                                v-if="canManageEnrollments"
                                                class="flex justify-end gap-2"
                                            >
                                                <Dialog
                                                    :open="
                                                        editEnrollmentId ===
                                                        enrollment.id
                                                    "
                                                    @update:open="
                                                        (open) =>
                                                            (editEnrollmentId =
                                                                open
                                                                    ? enrollment.id
                                                                    : null)
                                                    "
                                                >
                                                    <ActionTooltip
                                                        label="Editar"
                                                    >
                                                        <DialogTrigger as-child>
                                                            <Button
                                                                variant="outline"
                                                                size="icon-sm"
                                                            >
                                                                <Pencil
                                                                    class="size-4"
                                                                />
                                                                <span
                                                                    class="sr-only"
                                                                    >Editar</span
                                                                >
                                                            </Button>
                                                        </DialogTrigger>
                                                    </ActionTooltip>
                                                    <DialogContent>
                                                        <DialogHeader>
                                                            <DialogTitle
                                                                >Editar
                                                                matrícula</DialogTitle
                                                            >
                                                        </DialogHeader>
                                                        <Form
                                                            v-bind="
                                                                EnrollmentController.update.form(
                                                                    enrollment,
                                                                )
                                                            "
                                                            v-slot="{
                                                                errors,
                                                                processing,
                                                            }"
                                                            class="flex flex-col gap-4"
                                                            @success="
                                                                editEnrollmentId =
                                                                    null
                                                            "
                                                        >
                                                            <input
                                                                type="hidden"
                                                                name="student_id"
                                                                :value="
                                                                    enrollment.student_id
                                                                "
                                                            />
                                                            <input
                                                                type="hidden"
                                                                name="school_class_id"
                                                                :value="
                                                                    schoolClass.id
                                                                "
                                                            />
                                                            <EnrollmentStatusFields
                                                                :enrollment="
                                                                    enrollment
                                                                "
                                                                :errors="errors"
                                                                :id-prefix="`roster-${enrollment.id}-`"
                                                            />
                                                            <DialogFooter
                                                                class="gap-2"
                                                            >
                                                                <DialogClose
                                                                    as-child
                                                                >
                                                                    <Button
                                                                        variant="secondary"
                                                                        >Cancelar</Button
                                                                    >
                                                                </DialogClose>
                                                                <Button
                                                                    type="submit"
                                                                    :disabled="
                                                                        processing
                                                                    "
                                                                    >Salvar</Button
                                                                >
                                                            </DialogFooter>
                                                        </Form>
                                                    </DialogContent>
                                                </Dialog>
                                                <Dialog>
                                                    <ActionTooltip
                                                        label="Excluir"
                                                    >
                                                        <DialogTrigger as-child>
                                                            <Button
                                                                variant="destructive"
                                                                size="icon-sm"
                                                            >
                                                                <Trash2
                                                                    class="size-4"
                                                                />
                                                                <span
                                                                    class="sr-only"
                                                                    >Excluir</span
                                                                >
                                                            </Button>
                                                        </DialogTrigger>
                                                    </ActionTooltip>
                                                    <DialogContent>
                                                        <DialogHeader>
                                                            <DialogTitle
                                                                >Excluir esta
                                                                matrícula?</DialogTitle
                                                            >
                                                            <DialogDescription>
                                                                Só é possível
                                                                excluir uma
                                                                matrícula sem
                                                                mensalidades ou
                                                                certificado
                                                                vinculados. Esta
                                                                ação não pode
                                                                ser desfeita.
                                                            </DialogDescription>
                                                        </DialogHeader>
                                                        <Form
                                                            v-bind="
                                                                EnrollmentController.destroy.form(
                                                                    enrollment,
                                                                )
                                                            "
                                                            v-slot="{
                                                                processing,
                                                            }"
                                                        >
                                                            <DialogFooter
                                                                class="gap-2"
                                                            >
                                                                <DialogClose
                                                                    as-child
                                                                >
                                                                    <Button
                                                                        variant="secondary"
                                                                        >Cancelar</Button
                                                                    >
                                                                </DialogClose>
                                                                <Button
                                                                    type="submit"
                                                                    variant="destructive"
                                                                    :disabled="
                                                                        processing
                                                                    "
                                                                >
                                                                    Excluir
                                                                </Button>
                                                            </DialogFooter>
                                                        </Form>
                                                    </DialogContent>
                                                </Dialog>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                    </template>
                </CardContent>
            </Card>

            <Card v-if="isMonthly" class="lg:col-span-1">
                <CardHeader
                    class="flex flex-row items-center justify-between gap-4"
                >
                    <CardTitle>Competências mensais</CardTitle>
                    <Dialog v-if="canCloseMonth">
                        <DialogTrigger as-child>
                            <Button variant="outline" size="sm"
                                >Fechar competência</Button
                            >
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>Fechar competência</DialogTitle>
                                <DialogDescription>
                                    Escolha o mês a fechar. O boleto é único por
                                    instituição: fecha a competência de todas as
                                    turmas mensais desta instituição de uma vez,
                                    e não é possível fechar a mesma competência
                                    duas vezes.
                                </DialogDescription>
                            </DialogHeader>
                            <Form
                                v-bind="
                                    ChargeController.generateFromSchoolClass.form(
                                        schoolClass,
                                    )
                                "
                                v-slot="{ errors, processing }"
                                class="flex flex-col gap-4"
                            >
                                <div class="grid gap-2">
                                    <Label for="reference_month"
                                        >Competência</Label
                                    >
                                    <Input
                                        id="reference_month"
                                        name="reference_month"
                                        type="month"
                                        required
                                        placeholder="MM/AAAA"
                                        pattern="(0?[1-9]|1[0-2])/\d{4}|\d{4}-\d{2}"
                                        title="Mês e ano, por exemplo 12/2026"
                                    />
                                    <InputError
                                        :message="errors.reference_month"
                                    />
                                </div>
                                <DialogFooter class="gap-2">
                                    <DialogClose as-child>
                                        <Button variant="secondary"
                                            >Cancelar</Button
                                        >
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        :disabled="processing"
                                    >
                                        <Spinner v-if="processing" />
                                        Fechar competência
                                    </Button>
                                </DialogFooter>
                            </Form>
                        </DialogContent>
                    </Dialog>
                </CardHeader>
                <CardContent class="flex flex-col gap-3">
                    <p class="text-xs text-muted-foreground">
                        O fechamento é por instituição: cada competência abaixo
                        é o boleto único de
                        {{ schoolClass.course?.partner?.name ?? 'instituição' }}
                        e vale para todas as turmas mensais dela.
                    </p>
                    <p
                        v-if="monthlyCompetences.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Nenhuma competência fechada ainda para esta instituição.
                    </p>
                    <div v-else class="flex flex-col gap-3">
                        <div
                            v-for="{
                                charge,
                                isLegacy,
                                classItem,
                            } in monthlyCompetences"
                            :key="charge.id"
                            class="rounded-md border p-3"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="text-sm font-medium capitalize">{{
                                    formatMonthYear(charge.reference_month)
                                }}</span>
                                <Badge
                                    v-if="isChargeHeld(charge)"
                                    variant="destructive"
                                >
                                    Retido
                                </Badge>
                                <Badge
                                    v-else
                                    :variant="
                                        chargeStatusVariants[
                                            charge.asaas_status
                                        ]
                                    "
                                >
                                    {{
                                        chargeStatusLabels[charge.asaas_status]
                                    }}
                                </Badge>
                            </div>
                            <p class="mt-1 text-sm text-muted-foreground">
                                <template v-if="isLegacy">
                                    Cobrança antiga desta turma ·
                                </template>
                                <template v-else>
                                    Boleto da instituição nº {{ charge.id }} ·
                                </template>
                                {{ formatCurrency(charge.charged_value) }} ·
                                <template v-if="isChargeHeld(charge)">
                                    Aguardando confirmação
                                </template>
                                <template v-else>
                                    Vence {{ formatDate(charge.due_date) }}
                                </template>
                            </p>
                            <p v-if="!isLegacy" class="mt-1 text-sm">
                                <template v-if="classItem">
                                    Esta turma:
                                    {{ formatCurrency(classItem.amount) }}
                                    ({{ classItem.active_count }}
                                    {{
                                        classItem.active_count === 1
                                            ? 'aluno ativo'
                                            : 'alunos ativos'
                                    }})
                                </template>
                                <span v-else class="text-muted-foreground">
                                    Esta turma não entrou neste boleto.
                                </span>
                            </p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <ActionTooltip
                                    v-if="charge.boleto_url"
                                    label="Ver boleto"
                                >
                                    <Button
                                        as-child
                                        variant="outline"
                                        size="icon-sm"
                                    >
                                        <a
                                            :href="charge.boleto_url"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            <FileText class="size-4" />
                                            <span class="sr-only"
                                                >Ver boleto</span
                                            >
                                        </a>
                                    </Button>
                                </ActionTooltip>
                                <Form
                                    v-if="
                                        canManageCharges &&
                                        ['pending', 'overdue'].includes(
                                            charge.asaas_status,
                                        )
                                    "
                                    v-bind="
                                        ChargeController.refreshStatus.form(
                                            charge,
                                        )
                                    "
                                    v-slot="{ processing }"
                                >
                                    <ActionTooltip label="Atualizar status">
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            size="icon-sm"
                                            :disabled="processing"
                                        >
                                            <Spinner v-if="processing" />
                                            <RefreshCw v-else class="size-4" />
                                            <span class="sr-only"
                                                >Atualizar status</span
                                            >
                                        </Button>
                                    </ActionTooltip>
                                </Form>
                                <ActionTooltip
                                    v-if="canManageCharges"
                                    label="Editar"
                                >
                                    <Button
                                        as-child
                                        variant="outline"
                                        size="icon-sm"
                                    >
                                        <a :href="editCharge(charge).url">
                                            <Pencil class="size-4" />
                                            <span class="sr-only">Editar</span>
                                        </a>
                                    </Button>
                                </ActionTooltip>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Sheet :open="editSheetOpen" @update:open="editSheetOpen = $event">
            <SheetContent class="overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>Editar turma</SheetTitle>
                </SheetHeader>

                <Form
                    v-bind="SchoolClassController.update.form(schoolClass)"
                    v-slot="{ errors, processing }"
                    class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
                    @success="editSheetOpen = false"
                >
                    <SchoolClassFields
                        :school-class="schoolClass"
                        :courses="courses"
                        :errors="errors"
                    />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Cancelar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Salvar alterações
                        </Button>
                    </SheetFooter>
                </Form>
            </SheetContent>
        </Sheet>

        <Sheet :open="enrollSheetOpen" @update:open="enrollSheetOpen = $event">
            <SheetContent class="overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>Matricular aluno</SheetTitle>
                </SheetHeader>

                <Form
                    v-bind="EnrollmentController.store.form()"
                    v-slot="{ errors, processing }"
                    class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
                    @success="enrollSheetOpen = false"
                >
                    <input
                        type="hidden"
                        name="school_class_id"
                        :value="schoolClass.id"
                    />
                    <input
                        type="hidden"
                        name="new_student"
                        :value="enrollNewStudent ? '1' : '0'"
                    />

                    <div
                        class="grid grid-cols-2 gap-2"
                        role="group"
                        aria-label="Como matricular"
                    >
                        <Button
                            type="button"
                            :variant="!enrollNewStudent ? 'default' : 'outline'"
                            size="sm"
                            @click="enrollNewStudent = false"
                        >
                            Aluno já cadastrado
                        </Button>
                        <Button
                            type="button"
                            :variant="enrollNewStudent ? 'default' : 'outline'"
                            size="sm"
                            @click="enrollNewStudent = true"
                        >
                            Novo aluno
                        </Button>
                    </div>

                    <div v-if="!enrollNewStudent" class="grid gap-2">
                        <Label for="student_id">Aluno já cadastrado</Label>
                        <Select name="student_id">
                            <SelectTrigger id="student_id" class="w-full">
                                <SelectValue placeholder="Selecione um aluno" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="student in studentOptions"
                                    :key="student.id"
                                    :value="student.id.toString()"
                                >
                                    {{ student.full_name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.student_id" />
                    </div>
                    <StudentFields v-else :errors="errors" />

                    <EnrollmentStatusFields :errors="errors" />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Cancelar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Matricular
                        </Button>
                    </SheetFooter>
                </Form>
            </SheetContent>
        </Sheet>

        <Dialog :open="completeOpen" @update:open="completeOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Encerrar esta turma?</DialogTitle>
                    <DialogDescription>
                        Todos os certificados já foram emitidos. O status
                        passará para Concluída.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    v-bind="SchoolClassController.complete.form(schoolClass)"
                    v-slot="{ processing }"
                    @success="completeOpen = false"
                >
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button variant="secondary">Cancelar</Button>
                        </DialogClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Encerrar turma
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>

        <Dialog :open="bulkStatusOpen" @update:open="bulkStatusOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Alterar status</DialogTitle>
                    <DialogDescription>
                        Vai atualizar o status dos
                        {{ statusChangeEligibleSelected.length }} aluno(s)
                        abaixo.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="bulk-status">Novo status</Label>
                    <Select v-model="bulkStatusValue">
                        <SelectTrigger id="bulk-status" class="w-full">
                            <SelectValue placeholder="Selecione o status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="active">Ativa</SelectItem>
                            <SelectItem value="graduating"
                                >Concluinte</SelectItem
                            >
                            <SelectItem value="dropped_out">Evadida</SelectItem>
                            <SelectItem value="on_hold">Trancada</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid gap-2">
                    <Label for="bulk-status-date">Data efetiva</Label>
                    <Input
                        id="bulk-status-date"
                        v-model="bulkStatusDate"
                        type="date"
                    />
                    <p class="text-xs text-muted-foreground">
                        Usada na cobrança mensal: quem sai no mês já não entra
                        no boleto daquele mês.
                    </p>
                </div>
                <div class="grid gap-2">
                    <Label for="bulk-status-reason">Motivo</Label>
                    <Input
                        id="bulk-status-reason"
                        v-model="bulkStatusReason"
                        placeholder="Opcional, fica no histórico da matrícula"
                    />
                </div>
                <ul class="list-inside list-disc text-sm">
                    <li
                        v-for="enrollment in statusChangeEligibleSelected"
                        :key="enrollment.id"
                    >
                        {{ enrollment.student?.full_name }}
                    </li>
                </ul>
                <DialogFooter class="gap-2">
                    <Button variant="secondary" @click="bulkStatusOpen = false">
                        Cancelar
                    </Button>
                    <Button
                        :disabled="bulkStatusProcessing || !bulkStatusValue"
                        @click="submitBulkStatus"
                    >
                        <Spinner v-if="bulkStatusProcessing" />
                        Alterar status
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="bulkChargeAlertOpen"
            @update:open="bulkChargeAlertOpen = $event"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Não é possível gerar a cobrança</DialogTitle>
                </DialogHeader>
                <Alert>
                    <CircleAlert class="size-4" />
                    <AlertTitle>Verifique a seleção</AlertTitle>
                    <AlertDescription>{{
                        bulkChargeAlertMessage
                    }}</AlertDescription>
                </Alert>
                <DialogFooter>
                    <Button @click="bulkChargeAlertOpen = false">
                        Entendi
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="bulkChargeOpen" @update:open="bulkChargeOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Gerar cobrança consolidada</DialogTitle>
                    <DialogDescription>
                        Vai gerar uma única cobrança no Asaas cobrindo os
                        {{ selectedEnrollments.length }} aluno(s) abaixo.
                    </DialogDescription>
                </DialogHeader>
                <ul class="list-inside list-disc text-sm">
                    <li
                        v-for="enrollment in selectedEnrollments"
                        :key="enrollment.id"
                    >
                        {{ enrollment.student?.full_name }}
                    </li>
                </ul>
                <DialogFooter class="gap-2">
                    <Button variant="secondary" @click="bulkChargeOpen = false">
                        Cancelar
                    </Button>
                    <Button
                        :disabled="bulkChargeProcessing"
                        @click="submitBulkCharge"
                    >
                        <Spinner v-if="bulkChargeProcessing" />
                        Gerar cobrança
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="bulkCertificateOpen"
            @update:open="bulkCertificateOpen = $event"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Solicitar certificados</DialogTitle>
                    <DialogDescription>
                        Vai solicitar certificado para os
                        {{ certificateEligibleSelected.length }} aluno(s)
                        abaixo.
                    </DialogDescription>
                </DialogHeader>
                <ul class="list-inside list-disc text-sm">
                    <li
                        v-for="enrollment in certificateEligibleSelected"
                        :key="enrollment.id"
                    >
                        {{ enrollment.student?.full_name }}
                    </li>
                </ul>
                <DialogFooter class="gap-2">
                    <Button
                        variant="secondary"
                        @click="bulkCertificateOpen = false"
                    >
                        Cancelar
                    </Button>
                    <Button
                        :disabled="bulkCertificateProcessing"
                        @click="submitBulkCertificates"
                    >
                        <Spinner v-if="bulkCertificateProcessing" />
                        Solicitar certificados
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
