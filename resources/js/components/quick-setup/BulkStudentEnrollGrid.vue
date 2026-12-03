<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import EnrollmentController from '@/actions/App/Http/Controllers/EnrollmentController';
import StudentController from '@/actions/App/Http/Controllers/StudentController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

const props = defineProps<{
    schoolClassId: number;
}>();

const emit = defineEmits<{
    enrolled: [count: number];
}>();

type CreatedFlash = {
    type: 'partner' | 'course' | 'school_class' | 'student';
    id: number;
    name: string;
};

const VISIT_OPTIONS = { preserveState: true, preserveScroll: true } as const;

type StudentRowStatus = 'idle' | 'saving' | 'done' | 'error';
type StudentRow = {
    key: string;
    fullName: string;
    cpf: string;
    email: string;
    paymentMethod: string;
    status: StudentRowStatus;
    error?: string;
};

let rowCounter = 0;
function newRow(): StudentRow {
    rowCounter += 1;

    return {
        key: `row-${rowCounter}`,
        fullName: '',
        cpf: '',
        email: '',
        paymentMethod: '',
        status: 'idle',
    };
}

const studentRows = ref<StudentRow[]>([newRow(), newRow(), newRow()]);
const processingRows = ref(false);
const enrolledCount = ref(0);

function addRow() {
    studentRows.value.push(newRow());
}

function removeRow(key: string) {
    studentRows.value = studentRows.value.filter((row) => row.key !== key);
}

function todayIso(): string {
    return new Date().toISOString().slice(0, 10);
}

function firstErrorMessage(errors: Record<string, string>): string {
    return Object.values(errors)[0] ?? 'Não foi possível salvar.';
}

/**
 * Cria o aluno e, assim que o id chega pelo flash 'created', matricula-o na
 * turma recebida via prop — as duas chamadas ficam sequenciais por linha
 * para que um CPF duplicado numa linha nunca trave as demais.
 */
function createStudentAndEnroll(
    row: StudentRow,
): Promise<{ ok: boolean; error?: string }> {
    return new Promise((resolve) => {
        const stop = router.on('flash', (event) => {
            const created = (event as CustomEvent).detail?.flash?.created as
                CreatedFlash | undefined;

            if (created?.type !== 'student') {
                return;
            }

            stop();

            router.post(
                EnrollmentController.store().url,
                {
                    student_id: created.id,
                    school_class_id: props.schoolClassId,
                    enrollment_date: todayIso(),
                    status: 'active',
                    payment_method: row.paymentMethod || undefined,
                },
                {
                    ...VISIT_OPTIONS,
                    onSuccess: () => resolve({ ok: true }),
                    onError: (errors) =>
                        resolve({
                            ok: false,
                            error: firstErrorMessage(errors),
                        }),
                },
            );
        });

        router.post(
            StudentController.store().url,
            {
                full_name: row.fullName,
                cpf: row.cpf,
                email: row.email || undefined,
            },
            {
                ...VISIT_OPTIONS,
                onError: (errors) => {
                    stop();
                    resolve({ ok: false, error: firstErrorMessage(errors) });
                },
            },
        );
    });
}

async function submitRows() {
    processingRows.value = true;

    for (const row of studentRows.value) {
        if (row.status === 'done') {
            continue;
        }

        if (!row.fullName.trim() || !row.cpf.trim()) {
            if (row.fullName.trim() || row.cpf.trim()) {
                row.status = 'error';
                row.error = 'Nome e CPF são obrigatórios.';
            }

            continue;
        }

        row.status = 'saving';
        row.error = undefined;

        const result = await createStudentAndEnroll(row);
        row.status = result.ok ? 'done' : 'error';
        row.error = result.error;
    }

    enrolledCount.value = studentRows.value.filter(
        (row) => row.status === 'done',
    ).length;
    processingRows.value = false;
    emit('enrolled', enrolledCount.value);
}

function reset() {
    studentRows.value = [newRow(), newRow(), newRow()];
    enrolledCount.value = 0;
}

defineExpose({ enrolledCount, processingRows, reset });
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            v-for="(row, index) in studentRows"
            :key="row.key"
            class="grid grid-cols-1 items-start gap-2 rounded-md border p-3 sm:grid-cols-[1fr_140px_1fr_140px_auto]"
        >
            <div class="grid gap-1">
                <Label :for="`row-name-${row.key}`" class="sm:sr-only"
                    >Nome completo</Label
                >
                <Input
                    :id="`row-name-${row.key}`"
                    v-model="row.fullName"
                    placeholder="Nome completo"
                    :disabled="row.status === 'saving' || row.status === 'done'"
                />
            </div>
            <div class="grid gap-1">
                <Label :for="`row-cpf-${row.key}`" class="sm:sr-only"
                    >CPF</Label
                >
                <Input
                    :id="`row-cpf-${row.key}`"
                    v-model="row.cpf"
                    placeholder="CPF"
                    :disabled="row.status === 'saving' || row.status === 'done'"
                />
            </div>
            <div class="grid gap-1">
                <Label :for="`row-email-${row.key}`" class="sm:sr-only"
                    >E-mail (opcional)</Label
                >
                <Input
                    :id="`row-email-${row.key}`"
                    v-model="row.email"
                    placeholder="E-mail (opcional)"
                    :disabled="row.status === 'saving' || row.status === 'done'"
                />
            </div>
            <div class="grid gap-1">
                <Label :for="`row-payment-${row.key}`" class="sm:sr-only"
                    >Forma de pagamento</Label
                >
                <Input
                    :id="`row-payment-${row.key}`"
                    v-model="row.paymentMethod"
                    placeholder="Pagamento (opcional)"
                    :disabled="row.status === 'saving' || row.status === 'done'"
                />
            </div>
            <div class="flex items-center gap-2 sm:justify-end">
                <Spinner v-if="row.status === 'saving'" />
                <Check
                    v-else-if="row.status === 'done'"
                    class="size-4 text-success"
                />
                <Button
                    v-if="row.status !== 'saving'"
                    variant="ghost"
                    size="sm"
                    :aria-label="`Remover linha ${index + 1}`"
                    @click="removeRow(row.key)"
                >
                    <Trash2 class="size-4" />
                </Button>
            </div>
            <p v-if="row.error" class="col-span-full text-sm text-destructive">
                {{ row.error }}
            </p>
        </div>

        <Button
            variant="outline"
            class="w-fit"
            :disabled="processingRows"
            @click="addRow"
        >
            <Plus class="size-4" />
            Adicionar aluno
        </Button>

        <div class="flex items-center gap-3">
            <Button :disabled="processingRows" @click="submitRows">
                <Spinner v-if="processingRows" />
                Matricular alunos
            </Button>
            <p v-if="enrolledCount > 0" class="text-sm text-muted-foreground">
                {{ enrolledCount }} aluno(s) matriculado(s).
            </p>
        </div>
    </div>
</template>
