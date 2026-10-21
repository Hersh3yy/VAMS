<template>
    <Head :title="copy.title" />

    <main
        class="flex min-h-screen items-center justify-center bg-gray-100 px-4 py-16 dark:bg-gray-900"
    >
        <div class="w-full max-w-md text-center">
            <p
                class="text-sm font-semibold uppercase tracking-widest text-gray-500 dark:text-gray-400"
            >
                Error {{ status }}
            </p>
            <h1 class="mt-3 text-2xl font-semibold text-gray-900 dark:text-gray-100 sm:text-3xl">
                {{ copy.title }}
            </h1>
            <p class="mt-3 text-base text-gray-600 dark:text-gray-300">
                {{ copy.body }}
            </p>

            <div
                v-if="reference"
                class="mt-6 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
            >
                If it keeps happening, send this reference along:
                <code
                    class="ml-1 select-all rounded bg-gray-100 px-1.5 py-0.5 font-mono font-semibold text-gray-900 dark:bg-gray-700 dark:text-gray-100"
                    data-test="error-reference"
                    >{{ reference }}</code
                >
            </div>

            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <button type="button" class="btn-secondary" @click="goBack">Go back</button>
                <a href="/" class="btn-primary">Go to dashboard</a>
            </div>
        </div>
    </main>
</template>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    status: number;
    reference?: string | null;
}>();

const messages: Record<number, { title: string; body: string }> = {
    403: {
        title: "You don't have access to this",
        body: 'This page belongs to another account, or your account has not been given access yet.'
    },
    404: {
        title: "We couldn't find that page",
        body: 'It may have been moved or deleted. Check the link, or head back to your dashboard.'
    },
    500: {
        title: 'Something went wrong on our side',
        body: "It wasn't anything you did, and the error has been logged. Please try again in a moment."
    },
    503: {
        title: 'Down for a quick update',
        body: 'VAMS is being updated and will be back shortly. Please try again in a few minutes.'
    }
};

const copy = computed(() => messages[props.status] ?? messages[500]);

const goBack = () => {
    if (window.history.length > 1) {
        window.history.back();
    } else {
        window.location.href = '/';
    }
};
</script>
