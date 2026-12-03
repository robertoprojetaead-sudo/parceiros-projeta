<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import ActionTooltip from '@/components/ActionTooltip.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import { Label } from '@/components/ui/label';
import type { RouteFormDefinition } from '@/wayfinder';

type CatalogItem = {
    id: number;
    name: string;
    courses_count?: number;
    partners_count?: number;
    charge_type?: string | null;
};

const props = withDefaults(
    defineProps<{
        title: string;
        description: string;
        items: CatalogItem[];
        canManage: boolean;
        emptyLabel: string;
        addLabel: string;
        storeForm: () => RouteFormDefinition<'post'>;
        updateForm: (id: number) => RouteFormDefinition<'post'>;
        destroyForm: (id: number) => RouteFormDefinition<'post'>;
        /** Nome da chave em CatalogItem usada para exibir e bloquear exclusão (ex.: "courses_count", "partners_count"). */
        countKey?: 'courses_count' | 'partners_count';
        /** Rótulo exibido após a contagem (ex.: "curso(s)", "parceiro(s)"). */
        countLabel?: string;
        /** Tooltip do botão de excluir quando o item está em uso. */
        deleteDisabledLabel?: string;
    }>(),
    {
        countKey: 'courses_count',
        countLabel: 'curso(s)',
        deleteDisabledLabel: 'Em uso por um ou mais cursos.',
    },
);

function itemCount(item: CatalogItem): number {
    return item[props.countKey] ?? 0;
}

defineSlots<{
    'extra-fields'?: (props: {
        item?: CatalogItem;
        errors: Partial<Record<string, string>>;
    }) => unknown;
}>();
</script>

<template>
    <Card>
        <CardContent class="flex flex-col gap-4">
            <Heading
                variant="small"
                :title="title"
                :description="description"
            />

            <p v-if="items.length === 0" class="text-sm text-muted-foreground">
                {{ emptyLabel }}
            </p>

            <ul v-else class="flex flex-col divide-y">
                <li
                    v-for="item in items"
                    :key="item.id"
                    class="flex items-center justify-between gap-3 py-2"
                >
                    <div>
                        <div class="font-medium">{{ item.name }}</div>
                        <div class="text-xs text-muted-foreground">
                            {{ itemCount(item) }} {{ countLabel }}
                        </div>
                    </div>
                    <div v-if="canManage" class="flex gap-2">
                        <Dialog>
                            <ActionTooltip label="Editar">
                                <DialogTrigger as-child>
                                    <Button variant="outline" size="icon-sm">
                                        <Pencil class="size-4" />
                                        <span class="sr-only">Editar</span>
                                    </Button>
                                </DialogTrigger>
                            </ActionTooltip>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle
                                        >Editar {{ item.name }}</DialogTitle
                                    >
                                </DialogHeader>
                                <Form
                                    v-bind="updateForm(item.id)"
                                    v-slot="{ errors, processing }"
                                    class="flex flex-col gap-4"
                                >
                                    <div class="grid gap-2">
                                        <Label :for="`name-${item.id}`"
                                            >Nome</Label
                                        >
                                        <Input
                                            :id="`name-${item.id}`"
                                            name="name"
                                            :default-value="item.name"
                                            required
                                        />
                                        <InputError :message="errors.name" />
                                    </div>
                                    <slot
                                        name="extra-fields"
                                        :item="item"
                                        :errors="errors"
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
                            <ActionTooltip
                                :label="
                                    itemCount(item) > 0
                                        ? deleteDisabledLabel
                                        : 'Excluir'
                                "
                            >
                                <DialogTrigger as-child>
                                    <Button
                                        variant="destructive"
                                        size="icon-sm"
                                        :disabled="itemCount(item) > 0"
                                    >
                                        <Trash2 class="size-4" />
                                        <span class="sr-only">Excluir</span>
                                    </Button>
                                </DialogTrigger>
                            </ActionTooltip>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle
                                        >Excluir {{ item.name }}?</DialogTitle
                                    >
                                    <DialogDescription>
                                        Esta ação não pode ser desfeita.
                                    </DialogDescription>
                                </DialogHeader>
                                <Form
                                    v-bind="destroyForm(item.id)"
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
                </li>
            </ul>

            <Form
                v-if="canManage"
                v-bind="storeForm()"
                reset-on-success
                v-slot="{ errors, processing }"
                class="flex items-start gap-2 border-t pt-4"
            >
                <div class="flex-1">
                    <Input name="name" :placeholder="addLabel" required />
                    <InputError :message="errors.name" />
                </div>
                <slot name="extra-fields" :errors="errors" />
                <Button type="submit" :disabled="processing">Adicionar</Button>
            </Form>
        </CardContent>
    </Card>
</template>
