<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PartnerController from '@/actions/App/Http/Controllers/PartnerController';
import SchoolClassController from '@/actions/App/Http/Controllers/SchoolClassController';
import HeldChargesAlert from '@/components/charges/HeldChargesAlert.vue';
import Heading from '@/components/Heading.vue';
import PartnerFields from '@/components/partners/PartnerFields.vue';
import QuickSetupSheet from '@/components/quick-setup/QuickSetupSheet.vue';
import SchoolClassFields from '@/components/school-classes/SchoolClassFields.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { formatCurrency } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as classesIndex } from '@/routes/classes';
import { index as partnersIndex } from '@/routes/partners';
import type {
    BillingModality,
    Charge,
    CourseOption,
    CourseType,
    Partner,
    SchoolClass,
    SchoolClassOption,
    Segment,
} from '@/types';

defineProps<{
    stats: {
        certificatesIssuedThisMonth: number;
        pendingCharges: { count: number; total: number };
        overdueChargesCount: number;
        activePartnersCount: number;
        activeSchoolClassesCount: number;
    };
    activeSchoolClasses: SchoolClass[];
    activePartners: Partner[];
    courses: CourseOption[];
    partnerOptions: Pick<Partner, 'id' | 'name'>[];
    schoolClassOptions: SchoolClassOption[];
    courseTypes: CourseType[];
    billingModalities: BillingModality[];
    segments: Segment[];
    heldCharges: Charge[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const page = usePage();
const canManagePartners = computed(() =>
    page.props.auth.permissions.includes('partners.manage'),
);
const canManageClasses = computed(() =>
    page.props.auth.permissions.includes('classes.manage'),
);

const statusLabels: Record<SchoolClass['status'], string> = {
    planned: 'Planejada',
    in_progress: 'Em andamento',
    completed: 'Concluída',
};

const partnerSheetOpen = ref(false);
const editingPartner = ref<Partner | null>(null);

function openPartner(partner: Partner) {
    editingPartner.value = partner;
    partnerSheetOpen.value = true;
}

const classSheetOpen = ref(false);
const editingSchoolClass = ref<SchoolClass | null>(null);

function openSchoolClass(schoolClass: SchoolClass) {
    editingSchoolClass.value = schoolClass;
    classSheetOpen.value = true;
}

const quickSetupOpen = ref(false);
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                title="Painel"
                description="Visão geral e acesso rápido ao que está ativo agora."
            />
            <Button @click="quickSetupOpen = true">Cadastro rápido</Button>
        </div>

        <HeldChargesAlert :charges="heldCharges" />

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card>
                <CardHeader>
                    <CardTitle
                        class="text-xs font-semibold text-muted-foreground uppercase"
                    >
                        Certificados emitidos (mês)
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ stats.certificatesIssuedThisMonth }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle
                        class="text-xs font-semibold text-muted-foreground uppercase"
                    >
                        Cobranças pendentes
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ formatCurrency(stats.pendingCharges.total) }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ stats.pendingCharges.count }} cobrança(s)
                        <span v-if="stats.overdueChargesCount">
                            · {{ stats.overdueChargesCount }} vencida(s)</span
                        >
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle
                        class="text-xs font-semibold text-muted-foreground uppercase"
                    >
                        Parceiros ativos
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ stats.activePartnersCount }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle
                        class="text-xs font-semibold text-muted-foreground uppercase"
                    >
                        Turmas em andamento
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ stats.activeSchoolClassesCount }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader class="flex-row items-center justify-between">
                    <CardTitle>Turmas ativas</CardTitle>
                    <Button variant="link" as-child size="sm">
                        <Link :href="classesIndex()">Ver todas</Link>
                    </Button>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="activeSchoolClasses.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Nenhuma turma em andamento no momento.
                    </p>
                    <Table v-else>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Turma</TableHead>
                                <TableHead>Parceiro</TableHead>
                                <TableHead>Alunos</TableHead>
                                <TableHead>Status</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="schoolClass in activeSchoolClasses"
                                :key="schoolClass.id"
                                class="cursor-pointer"
                                @click="openSchoolClass(schoolClass)"
                            >
                                <TableCell>
                                    <div class="font-medium">
                                        {{ schoolClass.name }}
                                    </div>
                                    <div class="text-sm text-muted-foreground">
                                        {{ schoolClass.course?.name }}
                                    </div>
                                </TableCell>
                                <TableCell>{{
                                    schoolClass.course?.partner?.name
                                }}</TableCell>
                                <TableCell class="tabular-nums">
                                    {{ schoolClass.enrollments_count ?? 0 }}
                                </TableCell>
                                <TableCell>
                                    <Badge variant="default">
                                        {{ statusLabels[schoolClass.status] }}
                                    </Badge>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="flex-row items-center justify-between">
                    <CardTitle>Parceiros ativos</CardTitle>
                    <Button variant="link" as-child size="sm">
                        <Link :href="partnersIndex()">Ver todos</Link>
                    </Button>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="activePartners.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Nenhum parceiro ativo no momento.
                    </p>
                    <Table v-else>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nome</TableHead>
                                <TableHead>E-mail</TableHead>
                                <TableHead>Cursos</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="partner in activePartners"
                                :key="partner.id"
                                class="cursor-pointer"
                                @click="openPartner(partner)"
                            >
                                <TableCell>
                                    <div class="font-medium">
                                        {{ partner.name }}
                                    </div>
                                    <div class="text-sm text-muted-foreground">
                                        {{ partner.company_name }}
                                    </div>
                                </TableCell>
                                <TableCell>{{ partner.email }}</TableCell>
                                <TableCell class="tabular-nums">
                                    {{ partner.courses_count ?? 0 }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </div>

        <Sheet
            :open="partnerSheetOpen"
            @update:open="partnerSheetOpen = $event"
        >
            <SheetContent class="overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>
                        {{
                            canManagePartners
                                ? 'Editar parceiro'
                                : 'Ver parceiro'
                        }}
                    </SheetTitle>
                </SheetHeader>

                <Form
                    v-if="editingPartner"
                    v-bind="PartnerController.update.form(editingPartner)"
                    v-slot="{ errors, processing }"
                    class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
                    @success="partnerSheetOpen = false"
                >
                    <PartnerFields
                        :partner="editingPartner"
                        :segments="segments"
                        :errors="errors"
                    />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Fechar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Salvar alterações
                        </Button>
                    </SheetFooter>
                </Form>
            </SheetContent>
        </Sheet>

        <Sheet :open="classSheetOpen" @update:open="classSheetOpen = $event">
            <SheetContent class="overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>
                        {{ canManageClasses ? 'Editar turma' : 'Ver turma' }}
                    </SheetTitle>
                </SheetHeader>

                <Form
                    v-if="editingSchoolClass"
                    v-bind="
                        SchoolClassController.update.form(editingSchoolClass)
                    "
                    v-slot="{ errors, processing }"
                    class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
                    @success="classSheetOpen = false"
                >
                    <SchoolClassFields
                        :school-class="editingSchoolClass"
                        :courses="courses"
                        :errors="errors"
                    />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Fechar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Salvar alterações
                        </Button>
                    </SheetFooter>
                </Form>
            </SheetContent>
        </Sheet>

        <QuickSetupSheet
            v-model:open="quickSetupOpen"
            :partner-options="partnerOptions"
            :courses="courses"
            :course-types="courseTypes"
            :billing-modalities="billingModalities"
            :school-class-options="schoolClassOptions"
            :segments="segments"
        />
    </div>
</template>
