<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import CourseController from '@/actions/App/Http/Controllers/CourseController';
import ActionTooltip from '@/components/ActionTooltip.vue';
import CourseFields from '@/components/courses/CourseFields.vue';
import Heading from '@/components/Heading.vue';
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
import { formatCurrency, formatPercentage } from '@/lib/utils';
import { index } from '@/routes/courses';
import type {
    BillingModality,
    Course,
    CourseType,
    Paginated,
    Partner,
} from '@/types';

const props = defineProps<{
    courses: Paginated<Course>;
    filters: { q: string; partner_id: number | null };
    partners: Pick<Partner, 'id' | 'name'>[];
    courseTypes: CourseType[];
    billingModalities: BillingModality[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Cursos', href: index() }],
    },
});

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('courses.manage'),
);

const search = ref(props.filters.q);
const partnerFilter = ref(props.filters.partner_id?.toString() ?? 'all');

function applyFilters() {
    router.get(
        index().url,
        {
            q: search.value || undefined,
            partner_id:
                partnerFilter.value === 'all' ? undefined : partnerFilter.value,
        },
        { preserveState: true, replace: true },
    );
}

function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}

const sheetOpen = ref(false);
const editingCourse = ref<Course | null>(null);

function openCreate() {
    editingCourse.value = null;
    sheetOpen.value = true;
}

function openEdit(course: Course) {
    editingCourse.value = course;
    sheetOpen.value = true;
}
</script>

<template>
    <Head title="Cursos" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                title="Cursos"
                description="Cursos oferecidos pelos parceiros, com valor e percentual de certificação configurados."
            />
            <Button v-if="canManage" @click="openCreate">Novo curso</Button>
        </div>

        <form
            class="flex flex-col gap-2 sm:flex-row sm:items-center"
            @submit.prevent="applyFilters"
        >
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar por nome ou coordenador"
                class="sm:max-w-sm"
            />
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
            <Button type="submit" variant="secondary">Buscar</Button>
        </form>

        <Card v-if="courses.data.length === 0">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <p class="text-lg font-medium">Nenhum curso encontrado</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        filters.q || filters.partner_id
                            ? 'Nenhum curso corresponde a esse filtro.'
                            : 'Cadastre o primeiro curso para começar.'
                    }}
                </p>
                <Button v-if="canManage" class="mt-2" @click="openCreate">
                    Novo curso
                </Button>
            </CardContent>
        </Card>

        <template v-else>
            <div class="hidden overflow-x-auto lg:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nome</TableHead>
                            <TableHead>Parceiro</TableHead>
                            <TableHead>Tipo</TableHead>
                            <TableHead>Carga horária</TableHead>
                            <TableHead>Valor total</TableHead>
                            <TableHead>% certificado</TableHead>
                            <TableHead class="text-right">Ações</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="course in courses.data"
                            :key="course.id"
                        >
                            <TableCell>
                                <div class="font-medium">
                                    {{ course.name }}
                                </div>
                                <div
                                    v-if="course.coordinator_name"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ course.coordinator_name }}
                                </div>
                            </TableCell>
                            <TableCell>{{ course.partner?.name }}</TableCell>
                            <TableCell>
                                {{ course.course_type?.name }}
                                <span class="text-muted-foreground">
                                    · {{ course.billing_modality?.name }}
                                </span>
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ course.workload_hours }}h
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{ formatCurrency(course.total_value) }}
                            </TableCell>
                            <TableCell class="tabular-nums">
                                {{
                                    formatPercentage(
                                        course.certification_percentage,
                                    )
                                }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <ActionTooltip
                                        v-if="canManage"
                                        label="Editar"
                                    >
                                        <Button
                                            variant="outline"
                                            size="icon-sm"
                                            @click="openEdit(course)"
                                        >
                                            <Pencil class="size-4" />
                                            <span class="sr-only">Editar</span>
                                        </Button>
                                    </ActionTooltip>
                                    <Dialog v-if="canManage">
                                        <ActionTooltip
                                            :label="
                                                (course.school_classes_count ??
                                                    0) > 0
                                                    ? 'Não é possível excluir um curso com turmas cadastradas.'
                                                    : 'Excluir'
                                            "
                                        >
                                            <DialogTrigger as-child>
                                                <Button
                                                    variant="destructive"
                                                    size="icon-sm"
                                                    :disabled="
                                                        (course.school_classes_count ??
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
                                                        course.name
                                                    }}?</DialogTitle
                                                >
                                                <DialogDescription>
                                                    Esta ação não pode ser
                                                    desfeita.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <Form
                                                v-bind="
                                                    CourseController.destroy.form(
                                                        course,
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
                <Card v-for="course in courses.data" :key="course.id">
                    <CardContent class="flex flex-col gap-3">
                        <div>
                            <div class="font-medium">{{ course.name }}</div>
                            <div class="text-sm text-muted-foreground">
                                {{ course.partner?.name }}
                            </div>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">Tipo</dt>
                            <dd class="text-right">
                                {{ course.course_type?.name }}
                            </dd>
                            <dt class="text-muted-foreground">Modalidade</dt>
                            <dd class="text-right">
                                {{ course.billing_modality?.name }}
                            </dd>
                            <dt class="text-muted-foreground">Carga horária</dt>
                            <dd class="text-right tabular-nums">
                                {{ course.workload_hours }}h
                            </dd>
                            <dt class="text-muted-foreground">Valor total</dt>
                            <dd class="text-right tabular-nums">
                                {{ formatCurrency(course.total_value) }}
                            </dd>
                            <dt class="text-muted-foreground">% certificado</dt>
                            <dd class="text-right tabular-nums">
                                {{
                                    formatPercentage(
                                        course.certification_percentage,
                                    )
                                }}
                            </dd>
                        </dl>
                        <div v-if="canManage" class="flex justify-end gap-2">
                            <ActionTooltip label="Editar">
                                <Button
                                    variant="outline"
                                    size="icon-sm"
                                    @click="openEdit(course)"
                                >
                                    <Pencil class="size-4" />
                                    <span class="sr-only">Editar</span>
                                </Button>
                            </ActionTooltip>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div
                v-if="courses.links.length > 3"
                class="flex flex-wrap items-center justify-center gap-1"
            >
                <template v-for="(link, i) in courses.links" :key="i">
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
                        {{ editingCourse ? 'Editar curso' : 'Novo curso' }}
                    </SheetTitle>
                </SheetHeader>

                <Form
                    v-bind="
                        editingCourse
                            ? CourseController.update.form(editingCourse)
                            : CourseController.store.form()
                    "
                    v-slot="{ errors, processing }"
                    class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
                    @success="sheetOpen = false"
                >
                    <CourseFields
                        :course="editingCourse ?? undefined"
                        :partners="partners"
                        :course-types="courseTypes"
                        :billing-modalities="billingModalities"
                        :errors="errors"
                    />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Cancelar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            {{
                                editingCourse
                                    ? 'Salvar alterações'
                                    : 'Cadastrar curso'
                            }}
                        </Button>
                    </SheetFooter>
                </Form>
            </SheetContent>
        </Sheet>
    </div>
</template>
