<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import CourseController from '@/actions/App/Http/Controllers/CourseController';
import PartnerController from '@/actions/App/Http/Controllers/PartnerController';
import SchoolClassController from '@/actions/App/Http/Controllers/SchoolClassController';
import CourseFields from '@/components/courses/CourseFields.vue';
import PartnerFields from '@/components/partners/PartnerFields.vue';
import BulkStudentEnrollGrid from '@/components/quick-setup/BulkStudentEnrollGrid.vue';
import SchoolClassFields from '@/components/school-classes/SchoolClassFields.vue';
import { Button } from '@/components/ui/button';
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
import type {
    BillingModality,
    Course,
    CourseOption,
    CourseType,
    Partner,
    SchoolClass,
    SchoolClassOption,
    Segment,
} from '@/types';

const props = defineProps<{
    partnerOptions: Pick<Partner, 'id' | 'name'>[];
    courses: CourseOption[];
    courseTypes: CourseType[];
    billingModalities: BillingModality[];
    schoolClassOptions: SchoolClassOption[];
    segments: Segment[];
}>();

const open = defineModel<boolean>('open', { default: false });

/**
 * Toda troca de etapa (seleção ou criação) passa por aqui — mantém a trilha
 * do assistente e o sessionStorage sempre em sincronia.
 */
type StepNumber = 1 | 2 | 3 | 4;
type Mode = 'existing' | 'new';
type Ref = { id: number; name: string };
type CreatedFlash = {
    type: 'partner' | 'course' | 'school_class' | 'student';
    id: number;
    name: string;
};

const step = ref<StepNumber>(1);
const finished = ref(false);

const partnerMode = ref<Mode>('existing');
const courseMode = ref<Mode>('existing');
const classMode = ref<Mode>('existing');

const partner = ref<Ref | null>(null);
const course = ref<Ref | null>(null);
const schoolClass = ref<Ref | null>(null);

const selectedPartnerId = ref('');
const selectedCourseId = ref('');
const selectedSchoolClassId = ref('');

const coursesForPartner = computed(() =>
    partner.value
        ? props.courses.filter((c) => c.partner?.id === partner.value!.id)
        : [],
);
const schoolClassesForCourse = computed(() =>
    course.value
        ? props.schoolClassOptions.filter(
              (sc) => sc.course_id === course.value!.id,
          )
        : [],
);

const VISIT_OPTIONS = { preserveState: true, preserveScroll: true } as const;

function selectExistingPartner() {
    const found = props.partnerOptions.find(
        (p) => p.id.toString() === selectedPartnerId.value,
    );

    if (!found) {
        return;
    }

    setPartner(found);
}

function selectExistingCourse() {
    const found = coursesForPartner.value.find(
        (c) => c.id.toString() === selectedCourseId.value,
    );

    if (!found) {
        return;
    }

    setCourse(found);
}

function selectExistingSchoolClass() {
    const found = schoolClassesForCourse.value.find(
        (sc) => sc.id.toString() === selectedSchoolClassId.value,
    );

    if (!found) {
        return;
    }

    setSchoolClass(found);
}

function setPartner(value: Ref) {
    partner.value = value;
    // Trocar de parceiro invalida curso/turma escolhidos antes.
    course.value = null;
    schoolClass.value = null;
    selectedCourseId.value = '';
    selectedSchoolClassId.value = '';
    courseMode.value = 'existing';
    classMode.value = 'existing';
    step.value = 2;
    persistProgress();
}

function setCourse(value: Ref) {
    course.value = value;
    schoolClass.value = null;
    selectedSchoolClassId.value = '';
    classMode.value = 'existing';
    step.value = 3;
    persistProgress();
}

function setSchoolClass(value: Ref) {
    schoolClass.value = value;
    step.value = 4;
    persistProgress();
}

function goBack() {
    if (step.value > 1) {
        step.value = (step.value - 1) as StepNumber;
        persistProgress();
    }
}

/**
 * Ouve o flash 'created' (ver App\Http\Controllers\{Partner,Course,SchoolClass}Controller::store)
 * durante toda a vida do componente — só reage se a etapa correspondente
 * está em modo "novo", para não interferir com a etapa 4 (alunos), que tem
 * seu próprio ouvinte de uso único por linha.
 */
let stopFlashListener: (() => void) | undefined;

onMounted(() => {
    stopFlashListener = router.on('flash', (event) => {
        const created = (event as CustomEvent).detail?.flash?.created as
            CreatedFlash | undefined;

        if (!created) {
            return;
        }

        if (created.type === 'partner' && partnerMode.value === 'new') {
            setPartner({ id: created.id, name: created.name });
        } else if (created.type === 'course' && courseMode.value === 'new') {
            setCourse({ id: created.id, name: created.name });
        } else if (
            created.type === 'school_class' &&
            classMode.value === 'new'
        ) {
            setSchoolClass({ id: created.id, name: created.name });
        }
    });
});

onUnmounted(() => {
    stopFlashListener?.();
});

// --- Etapa 4 — matrícula em lote ----------------------------------------
// A grade em si (linhas, criação sequencial aluno→matrícula) vive em
// BulkStudentEnrollGrid.vue, reaproveitada também na página da Turma.

const enrolledCount = ref(0);
const bulkGrid = ref<InstanceType<typeof BulkStudentEnrollGrid>>();

function finish() {
    finished.value = true;
    clearProgress();
}

// --- Continuidade entre sessões (sessionStorage) -----------------------

const STORAGE_KEY = 'certflow.quickSetup';

type StoredProgress = {
    step: StepNumber;
    partner?: Ref;
    course?: Ref;
    schoolClass?: Ref;
};

function persistProgress() {
    const data: StoredProgress = {
        step: step.value,
        partner: partner.value ?? undefined,
        course: course.value ?? undefined,
        schoolClass: schoolClass.value ?? undefined,
    };
    sessionStorage.setItem(STORAGE_KEY, JSON.stringify(data));
}

function clearProgress() {
    sessionStorage.removeItem(STORAGE_KEY);
}

const resumeAvailable = ref<StoredProgress | null>(null);

function checkForResumableProgress() {
    const raw = sessionStorage.getItem(STORAGE_KEY);

    if (!raw) {
        return;
    }

    try {
        const data = JSON.parse(raw) as StoredProgress;

        if (data.step > 1) {
            resumeAvailable.value = data;
        }
    } catch {
        sessionStorage.removeItem(STORAGE_KEY);
    }
}

function resumeProgress() {
    if (!resumeAvailable.value) {
        return;
    }

    step.value = resumeAvailable.value.step;
    partner.value = resumeAvailable.value.partner ?? null;
    course.value = resumeAvailable.value.course ?? null;
    schoolClass.value = resumeAvailable.value.schoolClass ?? null;
    resumeAvailable.value = null;
}

function discardProgress() {
    clearProgress();
    resumeAvailable.value = null;
}

function resetWizard() {
    step.value = 1;
    finished.value = false;
    partnerMode.value = 'existing';
    courseMode.value = 'existing';
    classMode.value = 'existing';
    partner.value = null;
    course.value = null;
    schoolClass.value = null;
    selectedPartnerId.value = '';
    selectedCourseId.value = '';
    selectedSchoolClassId.value = '';
    bulkGrid.value?.reset();
    enrolledCount.value = 0;
    clearProgress();
}

function onSheetOpenChange(value: boolean) {
    open.value = value;

    if (value) {
        checkForResumableProgress();
    }
}

const stepLabels = ['Parceiro', 'Curso', 'Turma', 'Alunos'];

function stepState(index: number): 'done' | 'current' | 'pending' {
    const number = (index + 1) as StepNumber;

    if (finished.value || number < step.value) {
        return 'done';
    }

    if (number === step.value) {
        return 'current';
    }

    return 'pending';
}
</script>

<template>
    <Sheet :open="open" @update:open="onSheetOpenChange">
        <SheetContent class="overflow-y-auto sm:max-w-2xl">
            <SheetHeader>
                <SheetTitle>Cadastro rápido</SheetTitle>
            </SheetHeader>

            <div class="flex items-center gap-2 px-4">
                <template v-for="(label, index) in stepLabels" :key="label">
                    <div class="flex flex-1 flex-col items-center gap-1">
                        <span
                            class="flex h-7 w-7 items-center justify-center rounded-full text-xs font-semibold"
                            :class="{
                                'bg-success text-white':
                                    stepState(index) === 'done',
                                'bg-primary text-primary-foreground':
                                    stepState(index) === 'current',
                                'bg-muted text-muted-foreground':
                                    stepState(index) === 'pending',
                            }"
                        >
                            <Check
                                v-if="stepState(index) === 'done'"
                                class="size-4"
                            />
                            <template v-else>{{ index + 1 }}</template>
                        </span>
                        <span class="text-xs text-muted-foreground">{{
                            label
                        }}</span>
                    </div>
                    <div
                        v-if="index < stepLabels.length - 1"
                        class="mb-5 h-px flex-1 bg-border"
                    />
                </template>
            </div>

            <div
                v-if="resumeAvailable"
                class="mx-4 flex flex-col gap-2 rounded-md border bg-muted/50 p-3 text-sm"
            >
                <p>
                    Você tinha um cadastro em andamento:
                    <strong>{{ resumeAvailable.partner?.name }}</strong>
                    <template v-if="resumeAvailable.course">
                        → {{ resumeAvailable.course.name }}</template
                    >
                    <template v-if="resumeAvailable.schoolClass">
                        → {{ resumeAvailable.schoolClass.name }}</template
                    >
                </p>
                <div class="flex gap-2">
                    <Button size="sm" @click="resumeProgress">Continuar</Button>
                    <Button size="sm" variant="ghost" @click="discardProgress"
                        >Começar novo</Button
                    >
                </div>
            </div>

            <div
                v-if="!finished"
                class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
            >
                <!-- Etapa 1 — Parceiro -->
                <template v-if="step === 1">
                    <div class="inline-flex w-fit rounded-md border p-1">
                        <Button
                            size="sm"
                            :variant="
                                partnerMode === 'existing' ? 'default' : 'ghost'
                            "
                            @click="partnerMode = 'existing'"
                        >
                            Parceiro existente
                        </Button>
                        <Button
                            size="sm"
                            :variant="
                                partnerMode === 'new' ? 'default' : 'ghost'
                            "
                            @click="partnerMode = 'new'"
                        >
                            Novo parceiro
                        </Button>
                    </div>

                    <div v-if="partnerMode === 'existing'" class="grid gap-2">
                        <Label for="quick-partner">Parceiro</Label>
                        <Select v-model="selectedPartnerId">
                            <SelectTrigger id="quick-partner" class="w-full">
                                <SelectValue
                                    placeholder="Selecione um parceiro ativo"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in partnerOptions"
                                    :key="option.id"
                                    :value="option.id.toString()"
                                >
                                    {{ option.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Button
                            class="mt-2 w-fit"
                            :disabled="!selectedPartnerId"
                            @click="selectExistingPartner"
                        >
                            Continuar
                        </Button>
                    </div>

                    <Form
                        v-else
                        v-bind="PartnerController.store.form()"
                        v-slot="{ errors, processing }"
                        :options="VISIT_OPTIONS"
                        class="flex flex-col gap-4"
                    >
                        <PartnerFields :segments="segments" :errors="errors" />
                        <Button
                            type="submit"
                            class="w-fit"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Cadastrar e continuar
                        </Button>
                    </Form>
                </template>

                <!-- Etapa 2 — Curso -->
                <template v-if="step === 2 && partner">
                    <p class="text-sm text-muted-foreground">
                        Parceiro: <strong>{{ partner.name }}</strong>
                    </p>

                    <div class="inline-flex w-fit rounded-md border p-1">
                        <Button
                            size="sm"
                            :variant="
                                courseMode === 'existing' ? 'default' : 'ghost'
                            "
                            @click="courseMode = 'existing'"
                        >
                            Curso existente
                        </Button>
                        <Button
                            size="sm"
                            :variant="
                                courseMode === 'new' ? 'default' : 'ghost'
                            "
                            @click="courseMode = 'new'"
                        >
                            Novo curso
                        </Button>
                    </div>

                    <div v-if="courseMode === 'existing'" class="grid gap-2">
                        <Label for="quick-course">Curso</Label>
                        <Select v-model="selectedCourseId">
                            <SelectTrigger id="quick-course" class="w-full">
                                <SelectValue
                                    :placeholder="
                                        coursesForPartner.length
                                            ? 'Selecione um curso deste parceiro'
                                            : 'Este parceiro ainda não tem cursos'
                                    "
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in coursesForPartner"
                                    :key="option.id"
                                    :value="option.id.toString()"
                                >
                                    {{ option.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Button
                            class="mt-2 w-fit"
                            :disabled="!selectedCourseId"
                            @click="selectExistingCourse"
                        >
                            Continuar
                        </Button>
                    </div>

                    <Form
                        v-else
                        v-bind="CourseController.store.form()"
                        v-slot="{ errors, processing }"
                        :options="VISIT_OPTIONS"
                        class="flex flex-col gap-4"
                    >
                        <!--
                            Objeto parcial só para pré-preencher partner_id no
                            Select do CourseFields — os demais campos do
                            componente seguem opcionais e nascem em branco.
                        -->
                        <CourseFields
                            :course="
                                { partner_id: partner.id } as unknown as Course
                            "
                            :partners="partnerOptions"
                            :course-types="courseTypes"
                            :billing-modalities="billingModalities"
                            :errors="errors"
                        />
                        <Button
                            type="submit"
                            class="w-fit"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Cadastrar e continuar
                        </Button>
                    </Form>
                </template>

                <!-- Etapa 3 — Turma -->
                <template v-if="step === 3 && course">
                    <p class="text-sm text-muted-foreground">
                        Curso: <strong>{{ course.name }}</strong>
                    </p>

                    <div class="inline-flex w-fit rounded-md border p-1">
                        <Button
                            size="sm"
                            :variant="
                                classMode === 'existing' ? 'default' : 'ghost'
                            "
                            @click="classMode = 'existing'"
                        >
                            Turma existente
                        </Button>
                        <Button
                            size="sm"
                            :variant="classMode === 'new' ? 'default' : 'ghost'"
                            @click="classMode = 'new'"
                        >
                            Nova turma
                        </Button>
                    </div>

                    <div v-if="classMode === 'existing'" class="grid gap-2">
                        <Label for="quick-class">Turma</Label>
                        <Select v-model="selectedSchoolClassId">
                            <SelectTrigger id="quick-class" class="w-full">
                                <SelectValue
                                    :placeholder="
                                        schoolClassesForCourse.length
                                            ? 'Selecione uma turma deste curso'
                                            : 'Este curso ainda não tem turmas'
                                    "
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in schoolClassesForCourse"
                                    :key="option.id"
                                    :value="option.id.toString()"
                                >
                                    {{ option.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Button
                            class="mt-2 w-fit"
                            :disabled="!selectedSchoolClassId"
                            @click="selectExistingSchoolClass"
                        >
                            Continuar
                        </Button>
                    </div>

                    <Form
                        v-else
                        v-bind="SchoolClassController.store.form()"
                        v-slot="{ errors, processing }"
                        :options="VISIT_OPTIONS"
                        class="flex flex-col gap-4"
                    >
                        <SchoolClassFields
                            :school-class="
                                {
                                    course_id: course.id,
                                } as unknown as SchoolClass
                            "
                            :courses="courses"
                            :errors="errors"
                        />
                        <Button
                            type="submit"
                            class="w-fit"
                            :disabled="processing"
                        >
                            <Spinner v-if="processing" />
                            Cadastrar e continuar
                        </Button>
                    </Form>
                </template>

                <!-- Etapa 4 — Alunos, em lote -->
                <template v-if="step === 4 && schoolClass">
                    <p class="text-sm text-muted-foreground">
                        Matriculando alunos em
                        <strong>{{ schoolClass.name }}</strong>
                    </p>

                    <BulkStudentEnrollGrid
                        ref="bulkGrid"
                        :school-class-id="schoolClass.id"
                        @enrolled="enrolledCount = $event"
                    />
                </template>

                <SheetFooter
                    v-if="!(step === 4 && bulkGrid?.processingRows)"
                    class="flex-row justify-between gap-2 px-0"
                >
                    <Button v-if="step > 1" variant="ghost" @click="goBack">
                        Voltar
                    </Button>
                    <span v-else />
                    <Button
                        v-if="step === 4 && enrolledCount > 0"
                        variant="outline"
                        @click="finish"
                    >
                        Concluir
                    </Button>
                </SheetFooter>
            </div>

            <div
                v-else
                class="flex flex-1 flex-col items-center justify-center gap-4 px-4 text-center"
            >
                <Check class="size-10 text-success" />
                <p class="text-lg font-medium">
                    {{ enrolledCount }} aluno(s) matriculado(s) em
                    {{ schoolClass?.name }}
                </p>
                <div class="flex gap-2">
                    <Button variant="outline" @click="resetWizard">
                        Novo cadastro rápido
                    </Button>
                    <SheetClose as-child>
                        <Button>Fechar</Button>
                    </SheetClose>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
