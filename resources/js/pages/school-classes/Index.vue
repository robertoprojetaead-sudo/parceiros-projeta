<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, CircleCheck, Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import SchoolClassController from '@/actions/App/Http/Controllers/SchoolClassController';
import ActionTooltip from '@/components/ActionTooltip.vue';
import Heading from '@/components/Heading.vue';
import SchoolClassFields from '@/components/school-classes/SchoolClassFields.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { formatDate } from '@/lib/utils';
import { index, show } from '@/routes/classes';
import type { CourseOption, Paginated, SchoolClass } from '@/types';

const props = defineProps<{
    schoolClasses: Paginated<SchoolClass>;
    filters: { q: string; course_id: number | null };
    courses: CourseOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Turmas', href: index() }],
    },
});

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('classes.manage'),
);

const search = ref(props.filters.q);
const courseFilter = ref(props.filters.course_id?.toString() ?? 'all');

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

function applyFilters() {
    router.get(
        index().url,
        {
            q: search.value || undefined,
            course_id:
                courseFilter.value === 'all' ? undefined : courseFilter.value,
        },
        { preserveState: true, replace: true },
    );
}

function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}

const sheetOpen = ref(false);
const editingSchoolClass = ref<SchoolClass | null>(null);

function openCreate() {
    editingSchoolClass.value = null;
    sheetOpen.value = true;
}

function openEdit(schoolClass: SchoolClass) {
    editingSchoolClass.value = schoolClass;
    sheetOpen.value = true;
}

const completingId = ref<number | null>(null);
</script>

<template>
    <Head title="Turmas" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                title="Turmas"
                description="Turmas em execução de cada curso, com datas e status de andamento."
            />
            <Button v-if="canManage" @click="openCreate">Nova turma</Button>
        </div>

        <form
            class="flex flex-col gap-2 sm:flex-row sm:items-center"
            @submit.prevent="applyFilters"
        >
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar por nome ou código"
                class="sm:max-w-sm"
            />
            <Select v-model="courseFilter" @update:model-value="applyFilters">
                <SelectTrigger class="sm:w-56">
                    <SelectValue placeholder="Todos os cursos" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Todos os cursos</SelectItem>
                    <SelectItem
                        v-for="course in courses"
                        :key="course.id"
                        :value="course.id.toString()"
                    >
                        {{ course.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <Button type="submit" variant="secondary">Buscar</Button>
        </form>

        <Card v-if="schoolClasses.data.length === 0">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <p class="text-lg font-medium">Nenhuma turma encontrada</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        filters.q || filters.course_id
                            ? 'Nenhuma turma corresponde a esse filtro.'
                            : 'Cadastre a primeira turma para começar.'
                    }}
                </p>
                <Button v-if="canManage" class="mt-2" @click="openCreate">
                    Nova turma
                </Button>
            </CardContent>
        </Card>

        <template v-else>
            <div class="hidden overflow-x-auto lg:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Turma</TableHead>
                            <TableHead>Curso</TableHead>
                            <TableHead>Parceiro</TableHead>
                            <TableHead>Início</TableHead>
                            <TableHead>Término previsto</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead class="text-right">Ações</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="schoolClass in schoolClasses.data"
                            :key="schoolClass.id"
                        >
                            <TableCell>
                                <Link
                                    :href="show(schoolClass)"
                                    class="font-medium hover:underline"
                                >
                                    {{ schoolClass.name }}
                                </Link>
                                <div
                                    v-if="schoolClass.code"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ schoolClass.code }}
                                </div>
                            </TableCell>
                            <TableCell>{{
                                schoolClass.course?.name
                            }}</TableCell>
                            <TableCell>{{
                                schoolClass.course?.partner?.name
                            }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatDate(schoolClass.start_date) }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatDate(schoolClass.expected_end_date) }}
                            </TableCell>
                            <TableCell>
                                <div class="flex items-center gap-2">
                                    <Badge
                                        :variant="
                                            statusVariants[schoolClass.status]
                                        "
                                    >
                                        {{ statusLabels[schoolClass.status] }}
                                    </Badge>
                                    <ActionTooltip
                                        v-if="schoolClass.ready_to_complete"
                                        label="Todos os certificados já foram emitidos — pronta para encerrar"
                                    >
                                        <CircleCheck
                                            class="size-4 text-emerald-600"
                                        />
                                    </ActionTooltip>
                                </div>
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <ActionTooltip label="Abrir">
                                        <Button
                                            variant="outline"
                                            size="icon-sm"
                                            as-child
                                        >
                                            <Link :href="show(schoolClass)">
                                                <ArrowUpRight class="size-4" />
                                                <span class="sr-only"
                                                    >Abrir</span
                                                >
                                            </Link>
                                        </Button>
                                    </ActionTooltip>
                                    <ActionTooltip
                                        v-if="canManage"
                                        label="Editar"
                                    >
                                        <Button
                                            variant="outline"
                                            size="icon-sm"
                                            @click="openEdit(schoolClass)"
                                        >
                                            <Pencil class="size-4" />
                                            <span class="sr-only">Editar</span>
                                        </Button>
                                    </ActionTooltip>
                                    <Dialog
                                        v-if="
                                            canManage &&
                                            schoolClass.ready_to_complete
                                        "
                                        :open="completingId === schoolClass.id"
                                        @update:open="
                                            (open) =>
                                                (completingId = open
                                                    ? schoolClass.id
                                                    : null)
                                        "
                                    >
                                        <ActionTooltip label="Encerrar turma">
                                            <DialogTrigger as-child>
                                                <Button
                                                    variant="outline"
                                                    size="icon-sm"
                                                >
                                                    <CircleCheck
                                                        class="size-4"
                                                    />
                                                    <span class="sr-only"
                                                        >Encerrar turma</span
                                                    >
                                                </Button>
                                            </DialogTrigger>
                                        </ActionTooltip>
                                        <DialogContent>
                                            <DialogHeader>
                                                <DialogTitle
                                                    >Encerrar
                                                    {{
                                                        schoolClass.name
                                                    }}?</DialogTitle
                                                >
                                                <DialogDescription>
                                                    Todos os certificados já
                                                    foram emitidos. O status
                                                    passará para Concluída.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <Form
                                                v-bind="
                                                    SchoolClassController.complete.form(
                                                        schoolClass,
                                                    )
                                                "
                                                v-slot="{ processing }"
                                                @success="completingId = null"
                                            >
                                                <DialogFooter class="gap-2">
                                                    <DialogClose as-child>
                                                        <Button
                                                            variant="secondary"
                                                            >Cancelar</Button
                                                        >
                                                    </DialogClose>
                                                    <Button
                                                        type="submit"
                                                        :disabled="processing"
                                                    >
                                                        <Spinner
                                                            v-if="processing"
                                                        />
                                                        Encerrar turma
                                                    </Button>
                                                </DialogFooter>
                                            </Form>
                                        </DialogContent>
                                    </Dialog>
                                    <Dialog v-if="canManage">
                                        <ActionTooltip
                                            :label="
                                                (schoolClass.enrollments_count ??
                                                    0) > 0
                                                    ? 'Não é possível excluir uma turma com matrículas cadastradas.'
                                                    : 'Excluir'
                                            "
                                        >
                                            <DialogTrigger as-child>
                                                <Button
                                                    variant="destructive"
                                                    size="icon-sm"
                                                    :disabled="
                                                        (schoolClass.enrollments_count ??
                                                            0) > 0
                                                    "
                                                >
                                                    <Trash2 class="size-4" />
                                                    <span class="sr-only"
                                                        >Excluir</span
                                                    >
                                                </Button>
                                            </DialogTrigger>
                                        </ActionTooltip>
                                        <DialogContent>
                                            <DialogHeader>
                                                <DialogTitle
                                                    >Excluir
                                                    {{
                                                        schoolClass.name
                                                    }}?</DialogTitle
                                                >
                                                <DialogDescription>
                                                    Esta ação não pode ser
                                                    desfeita.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <Form
                                                v-bind="
                                                    SchoolClassController.destroy.form(
                                                        schoolClass,
                                                    )
                                                "
                                                v-slot="{ processing }"
                                            >
                                                <DialogFooter class="gap-2">
                                                    <DialogClose as-child>
                                                        <Button
                                                            variant="secondary"
                                                            >Cancelar</Button
                                                        >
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
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <div class="grid gap-3 lg:hidden">
                <Card
                    v-for="schoolClass in schoolClasses.data"
                    :key="schoolClass.id"
                >
                    <CardContent class="flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <Link
                                    :href="show(schoolClass)"
                                    class="font-medium hover:underline"
                                >
                                    {{ schoolClass.name }}
                                </Link>
                                <div class="text-sm text-muted-foreground">
                                    {{ schoolClass.course?.name }}
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <Badge
                                    :variant="
                                        statusVariants[schoolClass.status]
                                    "
                                >
                                    {{ statusLabels[schoolClass.status] }}
                                </Badge>
                                <ActionTooltip
                                    v-if="schoolClass.ready_to_complete"
                                    label="Todos os certificados já foram emitidos — pronta para encerrar"
                                >
                                    <CircleCheck
                                        class="size-4 text-emerald-600"
                                    />
                                </ActionTooltip>
                            </div>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">Parceiro</dt>
                            <dd class="text-right">
                                {{ schoolClass.course?.partner?.name }}
                            </dd>
                            <dt class="text-muted-foreground">Início</dt>
                            <dd class="text-right tabular-nums">
                                {{ formatDate(schoolClass.start_date) }}
                            </dd>
                            <dt class="text-muted-foreground">
                                Término previsto
                            </dt>
                            <dd class="text-right tabular-nums">
                                {{ formatDate(schoolClass.expected_end_date) }}
                            </dd>
                        </dl>
                        <div class="flex flex-wrap justify-end gap-2">
                            <ActionTooltip label="Abrir">
                                <Button
                                    variant="outline"
                                    size="icon-sm"
                                    as-child
                                >
                                    <Link :href="show(schoolClass)">
                                        <ArrowUpRight class="size-4" />
                                        <span class="sr-only">Abrir</span>
                                    </Link>
                                </Button>
                            </ActionTooltip>
                            <ActionTooltip v-if="canManage" label="Editar">
                                <Button
                                    variant="outline"
                                    size="icon-sm"
                                    @click="openEdit(schoolClass)"
                                >
                                    <Pencil class="size-4" />
                                    <span class="sr-only">Editar</span>
                                </Button>
                            </ActionTooltip>
                            <Dialog
                                v-if="
                                    canManage && schoolClass.ready_to_complete
                                "
                                :open="completingId === schoolClass.id"
                                @update:open="
                                    (open) =>
                                        (completingId = open
                                            ? schoolClass.id
                                            : null)
                                "
                            >
                                <ActionTooltip label="Encerrar turma">
                                    <DialogTrigger as-child>
                                        <Button
                                            variant="outline"
                                            size="icon-sm"
                                        >
                                            <CircleCheck class="size-4" />
                                            <span class="sr-only"
                                                >Encerrar turma</span
                                            >
                                        </Button>
                                    </DialogTrigger>
                                </ActionTooltip>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle
                                            >Encerrar
                                            {{ schoolClass.name }}?</DialogTitle
                                        >
                                        <DialogDescription>
                                            Todos os certificados já foram
                                            emitidos. O status passará para
                                            Concluída.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <Form
                                        v-bind="
                                            SchoolClassController.complete.form(
                                                schoolClass,
                                            )
                                        "
                                        v-slot="{ processing }"
                                        @success="completingId = null"
                                    >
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
                                                Encerrar turma
                                            </Button>
                                        </DialogFooter>
                                    </Form>
                                </DialogContent>
                            </Dialog>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div
                v-if="schoolClasses.links.length > 3"
                class="flex flex-wrap items-center justify-center gap-1"
            >
                <template v-for="(link, i) in schoolClasses.links" :key="i">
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

        <Sheet :open="sheetOpen" @update:open="sheetOpen = $event">
            <SheetContent class="overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>
                        {{ editingSchoolClass ? 'Editar turma' : 'Nova turma' }}
                    </SheetTitle>
                </SheetHeader>

                <Form
                    v-bind="
                        editingSchoolClass
                            ? SchoolClassController.update.form(
                                  editingSchoolClass,
                              )
                            : SchoolClassController.store.form()
                    "
                    v-slot="{ errors, processing }"
                    class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
                    @success="sheetOpen = false"
                >
                    <SchoolClassFields
                        :school-class="editingSchoolClass ?? undefined"
                        :courses="courses"
                        :errors="errors"
                    />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Cancelar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            {{
                                editingSchoolClass
                                    ? 'Salvar alterações'
                                    : 'Cadastrar turma'
                            }}
                        </Button>
                    </SheetFooter>
                </Form>
            </SheetContent>
        </Sheet>
    </div>
</template>
