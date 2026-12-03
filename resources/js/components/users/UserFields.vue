<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { User } from '@/types';

defineProps<{
    user?: User;
    errors: Partial<Record<string, string>>;
}>();
</script>

<template>
    <div class="grid gap-4">
        <div class="grid gap-2">
            <Label for="name">Nome</Label>
            <Input
                id="name"
                name="name"
                :default-value="user?.name"
                required
                placeholder="Nome completo"
            />
            <InputError :message="errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="email">E-mail</Label>
            <Input
                id="email"
                type="email"
                name="email"
                :default-value="user?.email"
                required
                placeholder="pessoa@projetaead.com.br"
            />
            <InputError :message="errors.email" />
        </div>

        <div class="grid gap-2">
            <Label for="role">Papel</Label>
            <Select name="role" :default-value="user?.role ?? 'Operacional'">
                <SelectTrigger id="role" class="w-full">
                    <SelectValue placeholder="Selecione o papel" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="Administrador">Administrador</SelectItem>
                    <SelectItem value="Operacional">Operacional</SelectItem>
                    <SelectItem value="Financeiro">Financeiro</SelectItem>
                    <SelectItem value="Consulta">Consulta</SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="errors.role" />
        </div>

        <p v-if="!user" class="text-sm text-muted-foreground">
            Um e-mail para definição de senha será enviado para o endereço
            informado — o admin não define a senha do usuário.
        </p>

        <Label
            v-else
            for="is_active"
            class="flex items-center gap-3 rounded-md border p-3"
        >
            <Checkbox
                id="is_active"
                name="is_active"
                :default-value="user.is_active"
            />
            <span class="flex flex-col gap-0.5">
                <span class="text-sm font-medium">Conta ativa</span>
                <span class="text-sm text-muted-foreground">
                    Desmarque para impedir que este usuário faça login.
                </span>
            </span>
        </Label>
        <InputError v-if="user" :message="errors.is_active" />
    </div>
</template>
