<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import EnrollmentController from '@/actions/App/Http/Controllers/EnrollmentController';
import EnrollmentStatusFields from '@/components/enrollments/EnrollmentStatusFields.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { formatDate } from '@/lib/utils';
import type { Enrollment, EnrollmentStatus, SchoolClassOption } from '@/types';

defineProps<{
    studentId: number;
    enrollments: Enrollment[];
    schoolClasses: SchoolClassOption[];
    canManage: boolean;
}>();

const statusLabels: Record<EnrollmentStatus, string> = {
    active: 'Ativa',
    graduating: 'Concluinte',
    dropped_out: 'Evadida',
    on_hold: 'Trancada',
};

const statusVariants: Record<
    EnrollmentStatus,
    'outline' | 'default' | 'secondary' | 'destructive'
> = {
    active: 'default',
    graduating: 'secondary',
    dropped_out: 'destructive',
    on_hold: 'outline',
};
</script>

<template>
    <div class="flex flex-col gap-4">
        <Heading
            variant="small"
            title="Matrículas"
            description="Turmas em que este aluno está matriculado."
        />

        <p
            v-if="enrollments.length === 0"
            class="text-sm text-muted-foreground"
        >
            Nenhuma matrícula cadastrada.
        </p>

        <ul v-else class="flex flex-col divide-y">
            <li
                v-for="enrollment in enrollments"
                :key="enrollment.id"
                class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <div class="font-medium">
                        {{ enrollment.school_class?.name }}
                    </div>
                    <div class="text-sm text-muted-foreground">
                        {{ enrollment.school_class?.course?.name }} ·
                        {{ enrollment.school_class?.course?.partner?.name }}
                    </div>
                    <div class="text-sm text-muted-foreground">
                        Matriculado em
                        {{ formatDate(enrollment.enrollment_date) }}
                        <span v-if="enrollment.payment_method">
                            · {{ enrollment.payment_method }}</span
                        >
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <Badge :variant="statusVariants[enrollment.status]">
                        {{ statusLabels[enrollment.status] }}
                    </Badge>
                    <template v-if="canManage">
                        <Dialog>
                            <DialogTrigger as-child>
                                <Button variant="outline" size="sm"
                                    >Editar</Button
                                >
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Editar matrícula</DialogTitle>
                                </DialogHeader>
                                <Form
                                    v-bind="
                                        EnrollmentController.update.form(
                                            enrollment,
                                        )
                                    "
                                    v-slot="{ errors, processing }"
                                    class="flex flex-col gap-4"
                                >
                                    <input
                                        type="hidden"
                                        name="student_id"
                                        :value="studentId"
                                    />
                                    <div class="grid gap-2">
                                        <Label
                                            :for="`school_class_id-${enrollment.id}`"
                                            >Turma</Label
                                        >
                                        <Select
                                            name="school_class_id"
                                            :default-value="
                                                enrollment.school_class_id.toString()
                                            "
                                        >
                                            <SelectTrigger
                                                :id="`school_class_id-${enrollment.id}`"
                                                class="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem
                                                    v-for="schoolClass in schoolClasses"
                                                    :key="schoolClass.id"
                                                    :value="
                                                        schoolClass.id.toString()
                                                    "
                                                >
                                                    {{ schoolClass.name }}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            :message="errors.school_class_id"
                                        />
                                    </div>
                                    <EnrollmentStatusFields
                                        :enrollment="enrollment"
                                        :errors="errors"
                                        :id-prefix="`${enrollment.id}-`"
                                    />
                                    <DialogFooter class="gap-2">
                                        <DialogClose as-child>
                                            <Button variant="secondary"
                                                >Cancelar</Button
                                            >
                                        </DialogClose>
                                        <Button
                                            type="submit"
                                            :disabled="processing"
                                            >Salvar</Button
                                        >
                                    </DialogFooter>
                                </Form>
                            </DialogContent>
                        </Dialog>

                        <Dialog>
                            <DialogTrigger as-child>
                                <Button variant="destructive" size="sm"
                                    >Excluir</Button
                                >
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle
                                        >Excluir esta matrícula?</DialogTitle
                                    >
                                    <DialogDescription>
                                        Só é possível excluir uma matrícula sem
                                        mensalidades ou certificado vinculados.
                                        Esta ação não pode ser desfeita.
                                    </DialogDescription>
                                </DialogHeader>
                                <Form
                                    v-bind="
                                        EnrollmentController.destroy.form(
                                            enrollment,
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
                    </template>
                </div>
            </li>
        </ul>

        <Form
            v-if="canManage"
            v-bind="EnrollmentController.store.form()"
            reset-on-success
            v-slot="{ errors, processing }"
            class="grid gap-4 border-t pt-4 sm:grid-cols-2"
        >
            <input type="hidden" name="student_id" :value="studentId" />

            <div class="grid gap-2">
                <Label for="new_school_class_id">Turma</Label>
                <Select name="school_class_id">
                    <SelectTrigger id="new_school_class_id" class="w-full">
                        <SelectValue placeholder="Selecione a turma" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="schoolClass in schoolClasses"
                            :key="schoolClass.id"
                            :value="schoolClass.id.toString()"
                        >
                            {{ schoolClass.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="errors.school_class_id" />
            </div>

            <div class="grid gap-2">
                <Label for="new_enrollment_date">Data da matrícula</Label>
                <Input
                    id="new_enrollment_date"
                    type="date"
                    name="enrollment_date"
                    required
                />
                <InputError :message="errors.enrollment_date" />
            </div>

            <div class="grid gap-2">
                <Label for="new_payment_method">Forma de pagamento</Label>
                <Input
                    id="new_payment_method"
                    name="payment_method"
                    placeholder="Opcional"
                />
                <InputError :message="errors.payment_method" />
            </div>

            <div class="grid gap-2">
                <Label for="new_status">Status</Label>
                <Select name="status" default-value="active">
                    <SelectTrigger id="new_status" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="active">Ativa</SelectItem>
                        <SelectItem value="graduating">Concluinte</SelectItem>
                        <SelectItem value="dropped_out">Evadida</SelectItem>
                        <SelectItem value="on_hold">Trancada</SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="errors.status" />
            </div>

            <div class="sm:col-span-2">
                <Button type="submit" :disabled="processing">Matricular</Button>
            </div>
        </Form>
    </div>
</template>
