<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    href: string;
    active?: boolean;
}>();

// The navbar is always black, so links use light text in both themes and
// the user's secondary (accent) color for the active underline.
const base =
    'inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 transition duration-150 ease-in-out focus:outline-none focus-visible:text-white';

const classes = computed(() =>
    props.active
        ? `${base} border-secondary text-white`
        : `${base} border-transparent text-gray-300 hover:text-white hover:border-gray-500`
);
</script>

<template>
    <Link :href="href" :class="classes">
        <slot />
    </Link>
</template>
