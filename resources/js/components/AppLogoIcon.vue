<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import logoUrl from '../../images/certflow.png';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <img
        :src="logoUrl"
        alt="Parceiros ProjetaEAD"
        :class="className"
        v-bind="$attrs"
    />
</template>
