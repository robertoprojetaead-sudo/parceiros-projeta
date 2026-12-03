<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { FileDown } from 'lucide-vue-next';
import { computed } from 'vue';
import ChargeController from '@/actions/App/Http/Controllers/ChargeController';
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
import { Spinner } from '@/components/ui/spinner';
import {
    formatCurrency,
    formatDate,
    formatMonthYear,
    toDateInputValue,
} from '@/lib/utils';
import { index } from '@/routes/charges';
import type { Charge, ChargeAsaasStatus, ChargeType } from '@/types';

const props = defineProps<{
    charge: Charge;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Cobranças', href: index() },
            { title: 'Detalhes da cobrança', href: '' },
        ],
    },
});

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

const historyActionLabels: Record<string, string> = {
    edited: 'Editada',
    cancelled: 'Cancelada',
    recalculated: 'Recalculada',
};

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('charges.manage'),
);

const isHeld = computed(
    () => !!props.charge.held_at && !props.charge.released_at,
);

const canEditOrCancel = computed(
    () =>
        canManage.value &&
        ['pending', 'overdue'].includes(props.charge.asaas_status),
);

const canEdit = computed(() => canEditOrCancel.value && !isHeld.value);
</script>

<template>
    <Head title="Detalhes da cobrança" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                :title="charge.partner?.name ?? 'Cobrança'"
                :description="
                    charge.course?.name ??
                    (charge.items?.length
                        ? `Boleto único da competência · ${charge.items.length} turma(s)`
                        : undefined)
                "
            />
            <Badge :variant="statusVariants[charge.asaas_status]">
                {{ statusLabels[charge.asaas_status] }}
            </Badge>
        </div>

        <div
            v-if="isHeld"
            class="flex flex-col gap-3 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-800 dark:bg-red-950/60 dark:text-red-100"
        >
            <div class="font-semibold uppercase">Alerta: confirmar boleto</div>
            <p>
                Este boleto foi retido e ainda não foi enviado ao Asaas nem ao
                parceiro. Confira os valores antes de confirmar.
            </p>
            <ul class="list-disc pl-5">
                <li v-for="reason in charge.hold_reasons ?? []" :key="reason">
                    {{ reason }}
                </li>
            </ul>
            <div class="grid max-w-md grid-cols-3 gap-2">
                <span></span>
                <span class="font-medium">Mês anterior</span>
                <span class="font-medium">Este mês</span>
                <span>Valor</span>
                <span>{{
                    charge.previous_charged_value
                        ? formatCurrency(charge.previous_charged_value)
                        : '—'
                }}</span>
                <span>{{ formatCurrency(charge.charged_value) }}</span>
                <span>Alunos ativos</span>
                <span>{{ charge.previous_active_count ?? '—' }}</span>
                <span>{{ charge.active_count ?? '—' }}</span>
            </div>
            <div v-if="canManage" class="flex flex-wrap gap-2">
                <Form
                    v-if="Number(charge.charged_value) > 0"
                    v-bind="ChargeController.release.form(charge)"
                    v-slot="{ processing }"
                >
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Confirmar e enviar boleto
                    </Button>
                </Form>
                <span v-else class="self-center">
                    Valor zerado: não há boleto a enviar. Cancele a cobrança se
                    estiver correto.
                </span>
                <Form
                    v-bind="ChargeController.recalculate.form(charge)"
                    v-slot="{ processing }"
                >
                    <Button
                        type="submit"
                        variant="outline"
                        class="border-red-300 bg-white text-red-900 hover:bg-red-100 dark:border-red-800 dark:bg-transparent dark:text-red-100 dark:hover:bg-red-900/40"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        Recalcular
                    </Button>
                </Form>
            </div>
            <p v-if="canManage" class="text-xs opacity-80">
                Para corrigir: ajuste o status das matrículas na turma (com a
                data efetiva) e clique em Recalcular. Este boleto é cancelado e
                a competência é fechada de novo com os dados corrigidos.
            </p>
        </div>

        <div
            v-else-if="charge.released_at"
            class="text-sm text-muted-foreground"
        >
            Boleto retido e confirmado em {{ formatDate(charge.released_at) }}
            <template v-if="charge.released_by">
                por {{ charge.released_by.name }}</template
            >.
        </div>

        <div class="grid max-w-md gap-3 rounded-lg border p-4 text-sm">
            <div class="flex justify-between">
                <span class="text-muted-foreground">Tipo</span>
                <span>{{ typeLabels[charge.type] }}</span>
            </div>
            <div v-if="charge.reference_month" class="flex justify-between">
                <span class="text-muted-foreground">Competência</span>
                <span class="capitalize">{{
                    formatMonthYear(charge.reference_month)
                }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-muted-foreground">Valor base</span>
                <span>{{ formatCurrency(charge.base_value) }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-muted-foreground">Percentual aplicado</span>
                <span>{{ charge.applied_percentage }}%</span>
            </div>
            <div class="flex justify-between">
                <span class="text-muted-foreground">Valor cobrado</span>
                <span class="font-medium">{{
                    formatCurrency(charge.charged_value)
                }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-muted-foreground">Vencimento</span>
                <span>{{ formatDate(charge.due_date) }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-muted-foreground">ID no Asaas</span>
                <span class="font-mono text-xs">{{
                    charge.asaas_charge_id
                }}</span>
            </div>
            <div v-if="charge.boleto_url" class="flex justify-between">
                <span class="text-muted-foreground">Boleto</span>
                <a
                    :href="charge.boleto_url"
                    target="_blank"
                    rel="noopener"
                    class="text-primary underline-offset-4 hover:underline"
                >
                    Ver boleto
                </a>
            </div>
        </div>

        <div
            v-if="charge.items && charge.items.length > 0"
            class="border-t pt-6"
        >
            <Heading
                variant="small"
                title="Turmas neste boleto"
                description="Memória do cálculo: parcela = valor por aluno ÷ duração × ativos no fechamento; acerto = valor total do aluno menos o já cobrado."
            />
            <div class="mt-4 overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-2 font-medium">Turma</th>
                            <th class="p-2 font-medium">Mês</th>
                            <th class="p-2 font-medium">Ativos</th>
                            <th class="p-2 font-medium">Entradas</th>
                            <th class="p-2 font-medium">Saídas</th>
                            <th class="p-2 text-right font-medium">Parcela</th>
                            <th class="p-2 text-right font-medium">
                                Acerto final
                            </th>
                            <th class="p-2 text-right font-medium">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in charge.items"
                            :key="item.id"
                            class="border-t"
                        >
                            <td class="p-2">
                                {{ item.school_class?.name ?? '—' }}
                                <div class="text-xs text-muted-foreground">
                                    {{ item.course?.name }}
                                </div>
                            </td>
                            <td class="p-2">
                                {{ item.month_index }}/{{
                                    item.duration_months
                                }}
                                <Badge
                                    v-if="item.is_final"
                                    variant="secondary"
                                    class="ml-1"
                                    >último</Badge
                                >
                            </td>
                            <td class="p-2">{{ item.active_count }}</td>
                            <td class="p-2">{{ item.entries_count }}</td>
                            <td class="p-2">
                                {{ item.exits_count }}
                                <div
                                    v-if="item.on_hold_exits_count"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ item.on_hold_exits_count }} trancado(s)
                                </div>
                            </td>
                            <td class="p-2 text-right">
                                {{ formatCurrency(item.installment_amount) }}
                            </td>
                            <td class="p-2 text-right">
                                {{ formatCurrency(item.settlement_amount) }}
                            </td>
                            <td class="p-2 text-right font-medium">
                                {{ formatCurrency(item.amount) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <Button as-child variant="outline">
                <a :href="ChargeController.report.url(charge)">
                    <FileDown />
                    Baixar relatório (PDF)
                </a>
            </Button>
        </div>

        <div v-if="canManage && !isHeld" class="flex flex-wrap gap-2">
            <Form
                v-bind="ChargeController.refreshStatus.form(charge)"
                v-slot="{ processing }"
            >
                <Button type="submit" variant="outline" :disabled="processing">
                    <Spinner v-if="processing" />
                    Sincronizar status com o Asaas
                </Button>
            </Form>
            <Form
                v-bind="ChargeController.resend.form(charge)"
                v-slot="{ processing }"
            >
                <Button type="submit" variant="outline" :disabled="processing">
                    <Spinner v-if="processing" />
                    Reenviar ao parceiro
                </Button>
            </Form>
        </div>

        <div v-if="canEdit" class="max-w-md border-t pt-6">
            <Heading
                variant="small"
                title="Editar cobrança"
                description="Só é possível alterar valor ou vencimento enquanto a cobrança não foi paga."
            />
            <Form
                v-bind="ChargeController.update.form(charge)"
                v-slot="{ errors, processing }"
                class="mt-4 flex flex-col gap-4"
            >
                <div class="grid gap-2">
                    <Label for="charged_value">Valor cobrado</Label>
                    <Input
                        id="charged_value"
                        name="charged_value"
                        type="number"
                        step="0.01"
                        min="0.01"
                        :default-value="charge.charged_value"
                        required
                    />
                    <InputError :message="errors.charged_value" />
                </div>
                <div class="grid gap-2">
                    <Label for="due_date">Vencimento</Label>
                    <Input
                        id="due_date"
                        name="due_date"
                        type="date"
                        :default-value="toDateInputValue(charge.due_date)"
                        required
                    />
                    <InputError :message="errors.due_date" />
                </div>
                <div>
                    <Button type="submit" :disabled="processing">
                        <Spinner v-if="processing" />
                        Salvar alterações
                    </Button>
                </div>
            </Form>
        </div>

        <div v-if="canEditOrCancel" class="max-w-md border-t pt-6">
            <Heading
                variant="small"
                title="Cancelar cobrança"
                :description="
                    isHeld
                        ? 'O boleto retido ainda não foi enviado ao Asaas; cancelar descarta esta competência para que possa ser gerada de novo.'
                        : 'Cancela a cobrança no Asaas. Não é possível desfazer.'
                "
            />
            <Dialog>
                <DialogTrigger as-child>
                    <Button variant="destructive" class="mt-4"
                        >Cancelar cobrança</Button
                    >
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancelar esta cobrança?</DialogTitle>
                        <DialogDescription>
                            A cobrança de
                            {{ formatCurrency(charge.charged_value) }} ({{
                                charge.partner?.name
                            }}) será cancelada no Asaas. Esta ação não pode ser
                            desfeita.
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        v-bind="ChargeController.destroy.form(charge)"
                        v-slot="{ processing }"
                    >
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button variant="secondary">Voltar</Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                            >
                                Cancelar cobrança
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>

        <div
            v-if="charge.histories && charge.histories.length > 0"
            class="max-w-md border-t pt-6"
        >
            <Heading variant="small" title="Histórico" />
            <ul class="mt-4 flex flex-col divide-y text-sm">
                <li
                    v-for="history in charge.histories"
                    :key="history.id"
                    class="flex flex-col gap-1 py-2"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-medium">{{
                            historyActionLabels[history.action] ??
                            history.action
                        }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            formatDate(history.created_at)
                        }}</span>
                    </div>
                    <div class="text-xs text-muted-foreground">
                        {{ history.user?.name ?? 'Usuário removido' }}
                        <template v-if="history.previous_charged_value">
                            — valor anterior:
                            {{ formatCurrency(history.previous_charged_value) }}
                        </template>
                        <template v-if="history.previous_due_date">
                            — vencimento anterior:
                            {{ formatDate(history.previous_due_date) }}
                        </template>
                    </div>
                </li>
            </ul>
        </div>

        <Link :href="index()" class="text-sm text-muted-foreground underline"
            >Voltar para cobranças</Link
        >
    </div>
</template>
