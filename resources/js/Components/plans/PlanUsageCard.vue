<template>
    <section
        v-if="plan && usage"
        class="rounded-lg border p-4 sm:p-5"
        :class="
            atLimit
                ? 'border-secondary bg-secondary/10'
                : 'border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800'
        "
        data-test="plan-usage-card"
    >
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0 flex-1">
                <p
                    class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400"
                >
                    {{ plan.name }} plan
                </p>

                <p class="mt-1 text-sm text-gray-900 dark:text-gray-100">
                    <template v-if="usage.limit === null">
                        {{ usage.used }} {{ label }} · unlimited
                    </template>
                    <template v-else>
                        <span class="font-semibold">{{ usage.used }} of {{ usage.limit }}</span>
                        {{ label }} used
                    </template>
                    <span class="text-gray-500 dark:text-gray-400">
                        · photos up to {{ plan.max_upload_mb }} MB each
                    </span>
                </p>

                <div
                    v-if="usage.limit !== null"
                    class="mt-2 h-1.5 w-full max-w-sm overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700"
                    role="progressbar"
                    :aria-valuenow="usage.used"
                    aria-valuemin="0"
                    :aria-valuemax="usage.limit"
                    :aria-label="`${usage.used} of ${usage.limit} ${label} used`"
                >
                    <div
                        class="h-full rounded-full bg-secondary transition-all"
                        :style="{ width: `${percent}%` }"
                    />
                </div>

                <p v-if="atLimit" class="mt-2 text-sm font-medium text-gray-900 dark:text-gray-100">
                    You've used all {{ usage.limit }} {{ label }} on the {{ plan.name }} plan.
                </p>
            </div>

            <div v-if="showUpgrade" class="shrink-0 sm:text-right">
                <a
                    :href="plan.upgrade_url!"
                    class="btn-primary inline-flex"
                    data-test="plan-upgrade"
                >
                    Upgrade to Pro
                </a>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    Unlimited albums, mosaics &amp; entries
                </p>
            </div>
        </div>
    </section>
</template>

<script setup lang="ts">
import type { PageProps } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        resource: 'albums' | 'mosaics' | 'entries';
        /** Show the upgrade button from this share of the limit onward (0–1). */
        nudgeAt?: number;
    }>(),
    { nudgeAt: 0.6 }
);

const page = usePage<PageProps>();
const plan = computed(() => page.props.plan ?? null);
const usage = computed(() => plan.value?.usage[props.resource] ?? null);
const label = computed(() => props.resource);

const percent = computed(() => {
    if (!usage.value || usage.value.limit === null || usage.value.limit === 0) return 0;
    return Math.min(100, Math.round((usage.value.used / usage.value.limit) * 100));
});

const atLimit = computed(
    () => !!usage.value && usage.value.limit !== null && usage.value.used >= usage.value.limit
);

const showUpgrade = computed(
    () =>
        !!plan.value?.upgrade_url &&
        plan.value.slug !== 'pro' &&
        !!usage.value &&
        usage.value.limit !== null &&
        usage.value.used / usage.value.limit >= props.nudgeAt
);

defineExpose({ atLimit });
</script>
