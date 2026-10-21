<template>
    <section
        class="mt-8 rounded-lg border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800"
        data-test="recent-errors"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Recent errors</h2>
            <a
                href="/telescope/exceptions"
                class="text-sm font-medium text-gray-600 underline hover:text-gray-900 dark:text-gray-300 dark:hover:text-white"
            >
                Open Telescope
            </a>
        </div>

        <p v-if="!errors" class="mt-2 text-sm text-gray-600 dark:text-gray-300">
            Telescope isn't recording on this server, so there's nothing to show.
        </p>

        <template v-else>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                <span
                    :class="
                        errors.last_24h > 0 ? 'font-semibold text-red-600 dark:text-red-400' : ''
                    "
                >
                    {{ errors.last_24h }} in the last 24 hours
                </span>
                · {{ errors.last_7d }} in the last 7 days
            </p>

            <p
                v-if="errors.groups.length === 0"
                class="mt-4 text-sm text-gray-500 dark:text-gray-400"
            >
                No exceptions this week.
            </p>

            <ul v-else class="mt-4 divide-y divide-gray-200 dark:divide-gray-700">
                <li v-for="group in errors.groups" :key="group.url" class="py-3">
                    <a :href="group.url" class="group block">
                        <div class="flex items-baseline justify-between gap-3">
                            <p
                                class="truncate font-mono text-sm font-semibold text-gray-900 group-hover:underline dark:text-gray-100"
                            >
                                {{ group.class }}
                            </p>
                            <span
                                class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-200"
                            >
                                ×{{ group.count }}
                            </span>
                        </div>
                        <p class="mt-0.5 line-clamp-2 text-sm text-gray-600 dark:text-gray-300">
                            {{ group.message }}
                        </p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Last seen {{ formatDate(group.last_seen) }}
                            <template v-if="group.reference"> · ref {{ group.reference }}</template>
                        </p>
                    </a>
                </li>
            </ul>
        </template>
    </section>
</template>

<script setup lang="ts">
export interface RecentErrorGroup {
    class: string;
    message: string;
    count: number;
    last_seen: string;
    reference: string | null;
    url: string;
}

export interface RecentErrors {
    last_24h: number;
    last_7d: number;
    groups: RecentErrorGroup[];
}

defineProps<{
    errors: RecentErrors | null;
}>();

const formatDate = (value: string): string =>
    new Date(value.replace(' ', 'T') + 'Z').toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short'
    });
</script>
