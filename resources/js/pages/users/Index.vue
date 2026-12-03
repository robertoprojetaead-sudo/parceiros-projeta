<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { computed, ref } from 'vue';
import UserController from '@/actions/App/Http/Controllers/UserController';
import ActionTooltip from '@/components/ActionTooltip.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import UserFields from '@/components/users/UserFields.vue';
import { index } from '@/routes/users';
import type { Paginated, User } from '@/types';

const props = defineProps<{
    users: Paginated<User>;
    filters: { q: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Usuários', href: index() }],
    },
});

const page = usePage();
const currentUserId = computed(() => page.props.auth.user.id);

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
const editingUser = ref<User | null>(null);

function openCreate() {
    editingUser.value = null;
    sheetOpen.value = true;
}

function openEdit(user: User) {
    editingUser.value = user;
    sheetOpen.value = true;
}
</script>

<template>
    <Head title="Usuários" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                title="Usuários"
                description="Contas internas com acesso ao sistema e seus papéis de acesso."
            />
            <Button @click="openCreate">Novo usuário</Button>
        </div>

        <form class="flex max-w-sm gap-2" @submit.prevent="applySearch">
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar por nome ou e-mail"
            />
            <Button type="submit" variant="secondary">Buscar</Button>
        </form>

        <Card v-if="users.data.length === 0">
            <CardContent
                class="flex flex-col items-center gap-2 py-12 text-center"
            >
                <p class="text-lg font-medium">Nenhum usuário encontrado</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    {{
                        filters.q
                            ? 'Nenhum usuário corresponde a essa busca.'
                            : 'Cadastre o primeiro usuário interno para começar.'
                    }}
                </p>
                <Button class="mt-2" @click="openCreate"> Novo usuário </Button>
            </CardContent>
        </Card>

        <template v-else>
            <div class="hidden md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nome</TableHead>
                            <TableHead>E-mail</TableHead>
                            <TableHead>Papel</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead class="text-right">Ações</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="user in users.data" :key="user.id">
                            <TableCell>
                                <div class="font-medium">
                                    {{ user.name }}
                                </div>
                            </TableCell>
                            <TableCell>{{ user.email }}</TableCell>
                            <TableCell>
                                <Badge variant="outline">{{ user.role }}</Badge>
                            </TableCell>
                            <TableCell>
                                <Badge
                                    :variant="
                                        user.is_active ? 'default' : 'outline'
                                    "
                                >
                                    {{ user.is_active ? 'Ativo' : 'Inativo' }}
                                </Badge>
                            </TableCell>
                            <TableCell class="text-right">
                                <ActionTooltip
                                    v-if="user.id !== currentUserId"
                                    label="Editar"
                                >
                                    <Button
                                        variant="outline"
                                        size="icon-sm"
                                        @click="openEdit(user)"
                                    >
                                        <Pencil class="size-4" />
                                        <span class="sr-only">Editar</span>
                                    </Button>
                                </ActionTooltip>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <div class="grid gap-3 md:hidden">
                <Card v-for="user in users.data" :key="user.id">
                    <CardContent class="flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-medium">
                                    {{ user.name }}
                                </div>
                                <div class="text-sm text-muted-foreground">
                                    {{ user.email }}
                                </div>
                            </div>
                            <Badge
                                :variant="
                                    user.is_active ? 'default' : 'outline'
                                "
                            >
                                {{ user.is_active ? 'Ativo' : 'Inativo' }}
                            </Badge>
                        </div>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">Papel</dt>
                            <dd class="text-right">
                                <Badge variant="outline">{{ user.role }}</Badge>
                            </dd>
                        </dl>
                        <div
                            v-if="user.id !== currentUserId"
                            class="flex justify-end gap-2"
                        >
                            <ActionTooltip label="Editar">
                                <Button
                                    variant="outline"
                                    size="icon-sm"
                                    @click="openEdit(user)"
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
                v-if="users.links.length > 3"
                class="flex flex-wrap items-center justify-center gap-1"
            >
                <template v-for="(link, i) in users.links" :key="i">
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
                        {{ editingUser ? 'Editar usuário' : 'Novo usuário' }}
                    </SheetTitle>
                </SheetHeader>

                <Form
                    v-bind="
                        editingUser
                            ? UserController.update.form(editingUser)
                            : UserController.store.form()
                    "
                    v-slot="{ errors, processing }"
                    class="flex flex-1 flex-col gap-6 overflow-y-auto px-4"
                    @success="sheetOpen = false"
                >
                    <UserFields
                        :user="editingUser ?? undefined"
                        :errors="errors"
                    />

                    <SheetFooter class="flex-row justify-end gap-2 px-0">
                        <SheetClose as-child>
                            <Button variant="ghost">Cancelar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            {{
                                editingUser
                                    ? 'Salvar alterações'
                                    : 'Cadastrar usuário'
                            }}
                        </Button>
                    </SheetFooter>
                </Form>
            </SheetContent>
        </Sheet>
    </div>
</template>
