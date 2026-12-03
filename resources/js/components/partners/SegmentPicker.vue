<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, Plus, X } from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxInput,
    ComboboxItem,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxViewport,
} from 'reka-ui';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import SegmentController from '@/actions/App/Http/Controllers/SegmentController';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { Segment } from '@/types';

const props = defineProps<{
    segments: Segment[];
    modelValue: number[];
}>();

const emit = defineEmits<{
    'update:modelValue': [number[]];
}>();

/**
 * Cópia local do catálogo — cresce quando um segmento é cadastrado rápido
 * aqui dentro, sem esperar um reload completo da página.
 */
const availableSegments = ref<Segment[]>([...props.segments]);
const search = ref('');
const quickCreating = ref(false);

const selectedSegments = computed(() =>
    props.modelValue
        .map((id) =>
            availableSegments.value.find((segment) => segment.id === id),
        )
        .filter((segment): segment is Segment => !!segment),
);

function toggle(id: number) {
    const next = props.modelValue.includes(id)
        ? props.modelValue.filter((value) => value !== id)
        : [...props.modelValue, id];

    emit('update:modelValue', next);
}

function remove(id: number) {
    emit(
        'update:modelValue',
        props.modelValue.filter((value) => value !== id),
    );
}

const trimmedSearch = computed(() => search.value.trim());

const hasExactMatch = computed(() =>
    availableSegments.value.some(
        (segment) =>
            segment.name.toLowerCase() === trimmedSearch.value.toLowerCase(),
    ),
);

const canQuickCreate = computed(
    () => trimmedSearch.value.length > 0 && !hasExactMatch.value,
);

/**
 * Segmento cadastrado aqui não existia antes — via de regra o parceiro que
 * o motivou já deve sair marcado, poupando um segundo clique no picker.
 */
function quickCreate() {
    const name = trimmedSearch.value;

    if (!name || quickCreating.value) {
        return;
    }

    quickCreating.value = true;

    router.post(
        SegmentController.store().url,
        { name },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                quickCreating.value = false;
            },
        },
    );
}

type CreatedFlash = { type: string; id: number; name: string };

let stopFlashListener: (() => void) | undefined;

onMounted(() => {
    stopFlashListener = router.on('flash', (event) => {
        const created = (event as CustomEvent).detail?.flash?.created as
            CreatedFlash | undefined;

        if (!created || created.type !== 'segment') {
            return;
        }

        if (
            !availableSegments.value.some(
                (segment) => segment.id === created.id,
            )
        ) {
            availableSegments.value.push({
                id: created.id,
                name: created.name,
            } as Segment);
        }

        if (!props.modelValue.includes(created.id)) {
            emit('update:modelValue', [...props.modelValue, created.id]);
        }

        search.value = '';
    });
});

onUnmounted(() => stopFlashListener?.());
</script>

<template>
    <div class="flex flex-col gap-2">
        <div v-if="selectedSegments.length" class="flex flex-wrap gap-1.5">
            <Badge
                v-for="segment in selectedSegments"
                :key="segment.id"
                variant="secondary"
                class="gap-1 py-1 pr-1"
            >
                {{ segment.name }}
                <button
                    type="button"
                    class="rounded-full p-0.5 hover:bg-muted-foreground/20"
                    @click="remove(segment.id)"
                >
                    <X class="size-3" />
                    <span class="sr-only">Remover {{ segment.name }}</span>
                </button>
            </Badge>
        </div>

        <ComboboxRoot
            :model-value="modelValue"
            multiple
            reset-search-term-on-select
            class="relative"
            @update:model-value="
                (value) =>
                    emit(
                        'update:modelValue',
                        (value as unknown as number[]) ?? [],
                    )
            "
        >
            <ComboboxAnchor
                class="flex h-9 w-full items-center gap-2 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs transition-[color,box-shadow] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
            >
                <ComboboxInput
                    v-model="search"
                    placeholder="Buscar segmento..."
                    class="h-full flex-1 bg-transparent outline-none placeholder:text-muted-foreground"
                />
                <ChevronsUpDown class="size-4 shrink-0 text-muted-foreground" />
            </ComboboxAnchor>

            <ComboboxPortal>
                <ComboboxContent
                    position="popper"
                    :side-offset="4"
                    class="relative z-50 max-h-64 w-[var(--reka-combobox-trigger-width)] overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md data-[side=bottom]:slide-in-from-top-2 data-[side=top]:slide-in-from-bottom-2 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
                >
                    <ComboboxViewport class="p-1">
                        <ComboboxItem
                            v-for="segment in availableSegments"
                            :key="segment.id"
                            :value="segment.id"
                            :text-value="segment.name"
                            class="relative flex cursor-default items-center gap-2 rounded-sm py-1.5 pr-2 pl-8 text-sm outline-hidden select-none data-[highlighted]:bg-accent data-[highlighted]:text-accent-foreground"
                            @select.prevent="toggle(segment.id)"
                        >
                            <span
                                class="absolute left-2 flex size-4 items-center justify-center"
                            >
                                <Check
                                    v-if="modelValue.includes(segment.id)"
                                    class="size-4"
                                />
                            </span>
                            {{ segment.name }}
                        </ComboboxItem>

                        <p
                            v-if="
                                availableSegments.length === 0 && !trimmedSearch
                            "
                            class="px-2 py-4 text-center text-sm text-muted-foreground"
                        >
                            Nenhum segmento cadastrado.
                        </p>
                    </ComboboxViewport>

                    <div
                        v-if="canQuickCreate"
                        class="border-t p-1"
                        :class="{
                            'border-t-0': availableSegments.length === 0,
                        }"
                    >
                        <button
                            type="button"
                            :disabled="quickCreating"
                            :class="
                                cn(
                                    'flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-sm hover:bg-accent hover:text-accent-foreground disabled:opacity-50',
                                )
                            "
                            @click="quickCreate"
                        >
                            <Spinner v-if="quickCreating" />
                            <Plus v-else class="size-4" />
                            Cadastrar "{{ trimmedSearch }}"
                        </button>
                    </div>
                </ComboboxContent>
            </ComboboxPortal>
        </ComboboxRoot>

        <input
            v-for="id in modelValue"
            :key="id"
            type="hidden"
            name="segment_ids[]"
            :value="id"
        />
    </div>
</template>
