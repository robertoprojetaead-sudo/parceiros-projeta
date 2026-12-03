<script setup lang="ts">
import { ref } from 'vue';
import DateInput from '@/components/DateInput.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatCpf, toDateInputValue } from '@/lib/utils';
import type { Student } from '@/types';

const props = defineProps<{
    student?: Student;
    errors: Partial<Record<string, string>>;
}>();

const cpf = ref(props.student ? formatCpf(props.student.cpf) : '');

function maskCpf(digits: string): string {
    if (digits.length > 9) {
        return digits.replace(
            /^(\d{3})(\d{3})(\d{3})(\d{1,2}).*/,
            '$1.$2.$3-$4',
        );
    }

    if (digits.length > 6) {
        return digits.replace(/^(\d{3})(\d{3})(\d{1,3}).*/, '$1.$2.$3');
    }

    if (digits.length > 3) {
        return digits.replace(/^(\d{3})(\d{1,3}).*/, '$1.$2');
    }

    return digits;
}

function onCpfInput(event: Event) {
    const digits = (event.target as HTMLInputElement).value
        .replace(/\D/g, '')
        .slice(0, 11);
    cpf.value = maskCpf(digits);
}

const addressZipcode = ref(props.student?.address_zipcode ?? '');
const addressStreet = ref(props.student?.address_street ?? '');
const addressNeighborhood = ref(props.student?.address_neighborhood ?? '');
const addressCity = ref(props.student?.address_city ?? '');
const addressState = ref(props.student?.address_state ?? '');

const cepLoading = ref(false);
const cepError = ref('');

function maskZipcode(digits: string): string {
    return digits.length > 5
        ? digits.replace(/^(\d{5})(\d{1,3}).*/, '$1-$2')
        : digits;
}

async function onZipcodeInput(event: Event) {
    const digits = (event.target as HTMLInputElement).value
        .replace(/\D/g, '')
        .slice(0, 8);
    addressZipcode.value = maskZipcode(digits);
    cepError.value = '';

    if (digits.length !== 8) {
        return;
    }

    cepLoading.value = true;

    try {
        const response = await fetch(
            `https://viacep.com.br/ws/${digits}/json/`,
        );
        const data = await response.json();

        if (data.erro) {
            cepError.value = 'CEP não encontrado.';

            return;
        }

        addressStreet.value = data.logradouro || addressStreet.value;
        addressNeighborhood.value = data.bairro || addressNeighborhood.value;
        addressCity.value = data.localidade || addressCity.value;
        addressState.value = data.uf || addressState.value;
    } catch {
        cepError.value = 'Não foi possível consultar o CEP agora.';
    } finally {
        cepLoading.value = false;
    }
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-2 sm:col-span-2">
            <Label for="full_name"
                >Nome completo <span class="text-destructive">*</span></Label
            >
            <Input
                id="full_name"
                name="full_name"
                :default-value="student?.full_name"
                required
                placeholder="Nome completo do aluno"
            />
            <InputError :message="errors.full_name" />
        </div>

        <div class="grid gap-2">
            <Label for="cpf">CPF <span class="text-destructive">*</span></Label>
            <Input
                id="cpf"
                name="cpf"
                v-model="cpf"
                required
                inputmode="numeric"
                maxlength="14"
                placeholder="000.000.000-00"
                @input="onCpfInput"
            />
            <InputError :message="errors.cpf" />
        </div>

        <div class="grid gap-2">
            <Label for="rg">RG</Label>
            <Input
                id="rg"
                name="rg"
                :default-value="student?.rg ?? undefined"
                placeholder="Opcional"
            />
            <InputError :message="errors.rg" />
        </div>

        <div class="grid gap-2">
            <Label for="birth_date">Data de nascimento</Label>
            <DateInput
                id="birth_date"
                name="birth_date"
                :default-value="toDateInputValue(student?.birth_date)"
            />
            <InputError :message="errors.birth_date" />
        </div>

        <div class="grid gap-2">
            <Label for="birthplace">Naturalidade</Label>
            <Input
                id="birthplace"
                name="birthplace"
                :default-value="student?.birthplace ?? undefined"
                placeholder="Cidade/UF de nascimento"
            />
            <InputError :message="errors.birthplace" />
        </div>

        <div class="grid gap-2">
            <Label for="phone">Telefone</Label>
            <Input
                id="phone"
                name="phone"
                :default-value="student?.phone ?? undefined"
                placeholder="(00) 00000-0000"
            />
            <InputError :message="errors.phone" />
        </div>

        <div class="grid gap-2">
            <Label for="email">E-mail</Label>
            <Input
                id="email"
                type="email"
                name="email"
                :default-value="student?.email ?? undefined"
                placeholder="aluno@email.com"
            />
            <InputError :message="errors.email" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="address_zipcode">CEP</Label>
            <div class="relative">
                <Input
                    id="address_zipcode"
                    name="address_zipcode"
                    v-model="addressZipcode"
                    inputmode="numeric"
                    maxlength="9"
                    placeholder="00000-000"
                    class="max-w-40"
                    @input="onZipcodeInput"
                />
                <Spinner
                    v-if="cepLoading"
                    class="absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground"
                />
            </div>
            <p v-if="cepError" class="text-sm text-destructive">
                {{ cepError }}
            </p>
            <p v-else class="text-sm text-muted-foreground">
                Preenche automaticamente o endereço abaixo.
            </p>
            <InputError :message="errors.address_zipcode" />
        </div>

        <div class="grid gap-2 sm:col-span-2">
            <Label for="address_street">Logradouro</Label>
            <Input
                id="address_street"
                name="address_street"
                v-model="addressStreet"
                placeholder="Rua, avenida..."
            />
            <InputError :message="errors.address_street" />
        </div>

        <div class="grid gap-2">
            <Label for="address_number">Número</Label>
            <Input
                id="address_number"
                name="address_number"
                :default-value="student?.address_number ?? undefined"
            />
            <InputError :message="errors.address_number" />
        </div>

        <div class="grid gap-2">
            <Label for="address_complement">Complemento</Label>
            <Input
                id="address_complement"
                name="address_complement"
                :default-value="student?.address_complement ?? undefined"
                placeholder="Opcional"
            />
            <InputError :message="errors.address_complement" />
        </div>

        <div class="grid gap-2">
            <Label for="address_neighborhood">Bairro</Label>
            <Input
                id="address_neighborhood"
                name="address_neighborhood"
                v-model="addressNeighborhood"
            />
            <InputError :message="errors.address_neighborhood" />
        </div>

        <div class="grid gap-2">
            <Label for="address_city">Cidade</Label>
            <Input
                id="address_city"
                name="address_city"
                v-model="addressCity"
            />
            <InputError :message="errors.address_city" />
        </div>

        <div class="grid gap-2">
            <Label for="address_state">Estado</Label>
            <Input
                id="address_state"
                name="address_state"
                maxlength="2"
                v-model="addressState"
                placeholder="UF"
            />
            <InputError :message="errors.address_state" />
        </div>
    </div>
</template>
