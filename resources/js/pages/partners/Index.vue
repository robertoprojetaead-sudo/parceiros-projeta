<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import PartnerController from '@/actions/App/Http/Controllers/PartnerController';
import ActionTooltip from '@/components/ActionTooltip.vue';
import Heading from '@/components/Heading.vue';
import PartnerFields from '@/components/partners/PartnerFields.vue';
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
import { formatCnpj } from '@/lib/utils';
import { index } from '@/routes/partners';
import type { Paginated, Partner, Segment } from '@/types';

const props = defineProps<{
    partners: Paginated<Partner>;
    filters: { q: string };
    segments: Segment[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Parceiros', href: index() }],
    },
});

const page = usePage();
const canManage = computed(() =>
    page.props.auth.permissions.includes('partners.manage'),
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
const editingPartner = ref<Partner | null>(null);

function openCreate() {
    editingPartner.value = null;
    sheetOpen.value = true;
}

function openEdit(partner: Partner) {
    editingPartner.value = partner;
    sheetOpen.value = true;
}
</script>

<template>
    <Head title="Parceiros" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                title="Parceiros"
                description="Instituições parceiras que oferecem cursos e são cobradas por certificado emitido."
            />
            <Button v-if="canManage" @click="openCreate">Novo parceiro</Button>
        </div>

        <form class="flex max-w-sm gap-2" @submit.prevent="applySearch">
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar por nome, razão social ou CNPJ"
            />
            <Button type="submit" variant="secondary">Buscar</Button>
        </form>

        <Card v-if="partners.data.length === 0">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <p class="text-lg font-medium">Nenhum parceiro encontrado</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        filters.q
                            ? 'Nenhum parceiro corresponde a essa busca.'
                            : 'Cadastre a primeira instituição parceira para começar.'
                    }}
                </p>
                <Button v-if="canManage" class="mt-2" @click="openCreate">
                    Novo parceiro
                </Button>
            </CardContent>
        </Card>

        <template v-else>
            <div class="hidden md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nome</TableHead>
                            <TableHead>CNPJ</TableHead>
                            <TableHead>E-mail</TableHead>
                            <TableHead>Cursos</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead class="text-right">Ações</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="partner in partners.data"
                            :key="partner.id"
                        >
                            <TableCell>
                                <div class="font-medium">
                                    {{ partner.name }}
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    {{ partner.company_name }}
                                </div>
                            </TableCell>
                            <TableCell class="font-mono text-sm tabular-nums">
                                {{ formatCnpj(partner.cnpj) }}
                            </TableCell>
                            <TableCell>{{ partner.email }}</TableCell>
                            <TableCell class="tabular-nums">
                                {{ partner.courses_count ?? 0 }}
                            </TableCell>
                            <TableCell>
                                <Badge
                                    :variant="
                                        partner.status === 'active'
                                            ? 'default'
                                            : 'outline'
                                    "
                                >
                                    {{
                                        partner.status === 'active'
                                            ? 'Ativo'
                                            : 'Inativo'
                                    }}
                                </Badge>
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
                                            @click="openEdit(partner)"
                                        >
                                            <Pencil class="size-4" />
                                            <span class="sr-only">Editar</span>
                                        </Button>
                                    </ActionTooltip>
                                    <Dialog v-if="canManage">
                                        <ActionTooltip
                                            :label="
                                                (partner.courses_count ?? 0) > 0
                                                    ? 'Não é possível excluir um parceiro com cursos cadastrados.'
                                                    : 'Excluir'
                                            "
                                        >
                                            <DialogTrigger as-child>
                                                <Button
                                                    variant="destructive"
                                                    size="icon-sm"
                                                    :disabled="
                                                        (partner.courses_count ??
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
                                                        partner.name
                                                    }}?</DialogTitle
                                                >
                                                <DialogDescription>
                                                    Esta ação não pode ser
                                                    desfeita.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <Form
                                                v-bind="
                                                    PartnerController.destroy.form(
                                                        partner,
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
                <Card v-for="partner in partners.data" :key="partner.id">
                    <CardContent class="flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-medium">
                                    {{ partner.name }}
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    {{ partner.company_name }}
                                </div>
                            </div>
                            <Badge
                                :variant="
                                    partner.status === 'active'
                                        ? 'default'
                                        : 'outline'
                                "
                            >
                                {{
                                    partner.status === 'active'
                                        ? 'Ativo'
                                        : 'Inativo'
                                }}
                            </Badge>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">CNPJ</dt>
                            <dd class="text-right font-mono tabular-nums">
                                {{ formatCnpj(partner.cnpj) }}
                            </dd>
                            <dt class="text-muted-foreground">E-mail</dt>
                            <dd class="text-right">{{ partner.email }}</dd>
                            <dt class="text-muted-foreground">Cursos</dt>
                            <dd class="text-right tabular-nums">
                                {{ partner.courses_count ?? 0 }}
                            </dd>
                        </dl>
                        <div v-if="canManage" class="flex justify-end gap-2">
                            <ActionTooltip label="Editar">
                                <Button
                                    variant="outline"
                                    size="icon-sm"
                                    @click="openEdit(partner)"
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
                v-if="partners.links.length > 3"
                class="flex flex-wrap items-center justify-center gap-1"
            >
                <template v-for="(link, i) in partners.links" :key="i">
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
                            editingPartner ? 'Editar parceiro' : 'Novo parceiro'
                        }}
                    </SheetTitle>
                </SheetHeader>

                <Form
                    v-bind="
                        editingPartner
                            ? PartnerController.update.form(editingPartner)
                            : PartnerController.store.form()
                    "
                    v-slot="{ errors, processing }"
                    class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
                    @success="sheetOpen = false"
                >
                    <PartnerFields
                        :partner="editingPartner ?? undefined"
                        :segments="segments"
                        :errors="errors"
                    />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Cancelar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            {{
                                editingPartner
                                    ? 'Salvar alterações'
                                    : 'Cadastrar parceiro'
                            }}
                        </Button>
                    </SheetFooter>
                </Form>
            </SheetContent>
        </Sheet>
    </div>
</template>
