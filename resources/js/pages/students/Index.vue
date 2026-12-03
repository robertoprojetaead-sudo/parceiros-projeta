<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { Eye, Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import StudentController from '@/actions/App/Http/Controllers/StudentController';
import ActionTooltip from '@/components/ActionTooltip.vue';
import Heading from '@/components/Heading.vue';
import EnrollmentsSection from '@/components/students/EnrollmentsSection.vue';
import StudentFields from '@/components/students/StudentFields.vue';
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
import { formatCpf } from '@/lib/utils';
import { index } from '@/routes/students';
import type { Paginated, SchoolClassOption, Student } from '@/types';

const props = defineProps<{
    students: Paginated<Student>;
    filters: { q: string };
    schoolClasses: SchoolClassOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Alunos', href: index() }],
    },
});

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('students.manage'),
);

const search = ref(props.filters.q);

function applySearch() {
    router.get(
        index().url,
        { q: search.value || undefined },
        { preserveState: true, replace: true },
    );
}

function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}

const sheetOpen = ref(false);
const editingStudentId = ref<number | null>(null);
const editingStudent = computed(() =>
    editingStudentId.value === null
        ? null
        : (props.students.data.find(
              (student) => student.id === editingStudentId.value,
          ) ?? null),
);

function openCreate() {
    editingStudentId.value = null;
    sheetOpen.value = true;
}

function openEdit(student: Student) {
    editingStudentId.value = student.id;
    sheetOpen.value = true;
}
</script>

<template>
    <Head title="Alunos" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                title="Alunos"
                description="Alunos cadastrados e suas matrículas em turmas dos parceiros."
            />
            <Button v-if="canManage" @click="openCreate">Novo aluno</Button>
        </div>

        <form class="flex max-w-sm gap-2" @submit.prevent="applySearch">
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar por nome ou e-mail"
            />
            <Button type="submit" variant="secondary">Buscar</Button>
        </form>

        <Card v-if="students.data.length === 0">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <p class="text-lg font-medium">Nenhum aluno encontrado</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        filters.q
                            ? 'Nenhum aluno corresponde a essa busca.'
                            : 'Cadastre o primeiro aluno para começar.'
                    }}
                </p>
                <Button v-if="canManage" class="mt-2" @click="openCreate">
                    Novo aluno
                </Button>
            </CardContent>
        </Card>

        <template v-else>
            <div class="hidden overflow-x-auto md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nome</TableHead>
                            <TableHead>CPF</TableHead>
                            <TableHead>E-mail</TableHead>
                            <TableHead>Telefone</TableHead>
                            <TableHead>Matrículas</TableHead>
                            <TableHead class="text-right">Ações</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="student in students.data"
                            :key="student.id"
                        >
                            <TableCell class="font-medium">
                                {{ student.full_name }}
                            </TableCell>
                            <TableCell class="font-mono text-sm tabular-nums">
                                {{ formatCpf(student.cpf) }}
                            </TableCell>
                            <TableCell>{{ student.email }}</TableCell>
                            <TableCell>{{ student.phone }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{ student.enrollments_count ?? 0 }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <ActionTooltip
                                        :label="canManage ? 'Editar' : 'Ver'"
                                    >
                                        <Button
                                            variant="outline"
                                            size="icon-sm"
                                            @click="openEdit(student)"
                                        >
                                            <component
                                                :is="canManage ? Pencil : Eye"
                                                class="size-4"
                                            />
                                            <span class="sr-only">{{
                                                canManage ? 'Editar' : 'Ver'
                                            }}</span>
                                        </Button>
                                    </ActionTooltip>
                                    <Dialog v-if="canManage">
                                        <ActionTooltip
                                            :label="
                                                (student.enrollments_count ??
                                                    0) > 0
                                                    ? 'Não é possível excluir um aluno com matrículas cadastradas.'
                                                    : 'Excluir'
                                            "
                                        >
                                            <DialogTrigger as-child>
                                                <Button
                                                    variant="destructive"
                                                    size="icon-sm"
                                                    :disabled="
                                                        (student.enrollments_count ??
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
                                                        student.full_name
                                                    }}?</DialogTitle
                                                >
                                                <DialogDescription>
                                                    Esta ação não pode ser
                                                    desfeita.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <Form
                                                v-bind="
                                                    StudentController.destroy.form(
                                                        student,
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

            <div class="grid gap-3 md:hidden">
                <Card v-for="student in students.data" :key="student.id">
                    <CardContent class="flex flex-col gap-3">
                        <div class="font-medium">{{ student.full_name }}</div>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">CPF</dt>
                            <dd class="text-right font-mono tabular-nums">
                                {{ formatCpf(student.cpf) }}
                            </dd>
                            <dt class="text-muted-foreground">E-mail</dt>
                            <dd class="text-right">{{ student.email }}</dd>
                            <dt class="text-muted-foreground">Matrículas</dt>
                            <dd class="text-right tabular-nums">
                                {{ student.enrollments_count ?? 0 }}
                            </dd>
                        </dl>
                        <div class="flex justify-end gap-2">
                            <ActionTooltip
                                :label="canManage ? 'Editar' : 'Ver'"
                            >
                                <Button
                                    variant="outline"
                                    size="icon-sm"
                                    @click="openEdit(student)"
                                >
                                    <component
                                        :is="canManage ? Pencil : Eye"
                                        class="size-4"
                                    />
                                    <span class="sr-only">{{
                                        canManage ? 'Editar' : 'Ver'
                                    }}</span>
                                </Button>
                            </ActionTooltip>
                            <Dialog v-if="canManage">
                                <ActionTooltip
                                    :label="
                                        (student.enrollments_count ?? 0) > 0
                                            ? 'Não é possível excluir um aluno com matrículas cadastradas.'
                                            : 'Excluir'
                                    "
                                >
                                    <DialogTrigger as-child>
                                        <Button
                                            variant="destructive"
                                            size="icon-sm"
                                            :disabled="
                                                (student.enrollments_count ??
                                                    0) > 0
                                            "
                                        >
                                            <Trash2 class="size-4" />
                                            <span class="sr-only">Excluir</span>
                                        </Button>
                                    </DialogTrigger>
                                </ActionTooltip>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle
                                            >Excluir
                                            {{
                                                student.full_name
                                            }}?</DialogTitle
                                        >
                                        <DialogDescription>
                                            Esta ação não pode ser desfeita.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <Form
                                        v-bind="
                                            StudentController.destroy.form(
                                                student,
                                            )
                                        "
                                        v-slot="{ processing }"
                                    >
                                        <DialogFooter class="gap-2">
                                            <DialogClose as-child>
                                                <Button variant="secondary"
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
                    </CardContent>
                </Card>
            </div>

            <div
                v-if="students.links.length > 3"
                class="flex flex-wrap items-center justify-center gap-1"
            >
                <template v-for="(link, i) in students.links" :key="i">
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
                        {{
                            editingStudent
                                ? canManage
                                    ? 'Editar aluno'
                                    : 'Ver aluno'
                                : 'Novo aluno'
                        }}
                    </SheetTitle>
                </SheetHeader>

                <Form
                    v-bind="
                        editingStudent
                            ? StudentController.update.form(editingStudent)
                            : StudentController.store.form()
                    "
                    v-slot="{ errors, processing }"
                    class="flex flex-col gap-6 px-4"
                    @success="sheetOpen = false"
                >
                    <StudentFields
                        :student="editingStudent ?? undefined"
                        :errors="errors"
                    />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Cancelar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            {{
                                editingStudent
                                    ? 'Salvar alterações'
                                    : 'Cadastrar aluno'
                            }}
                        </Button>
                    </SheetFooter>
                </Form>

                <div v-if="editingStudent" class="border-t px-4 pt-6 pb-4">
                    <EnrollmentsSection
                        :student-id="editingStudent.id"
                        :enrollments="editingStudent.enrollments ?? []"
                        :school-classes="schoolClasses"
                        :can-manage="canManage"
                    />
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>
