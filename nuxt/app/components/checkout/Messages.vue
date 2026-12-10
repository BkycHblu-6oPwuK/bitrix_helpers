<script setup lang="ts">

/** Ошибки и предупреждения штатного компонента оформления по блокам (AUTH, REGION, DELIVERY, PAY_SYSTEM, PROPERTY, MAIN) */
const props = defineProps<{ blocks: string[] }>()

const ctx = useCheckoutPage()

const collect = (source: Record<string, string[]>) => [...new Set(props.blocks.flatMap(block => source[block] ?? []))]

const errors = computed(() => collect(ctx.blockErrors))
const warnings = computed(() => collect(ctx.blockWarnings))
</script>

<template>
    <div v-if="errors.length || warnings.length" class="space-y-2">
        <div
            v-if="errors.length"
            role="alert"
            class="rounded-lg border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 px-4 py-3 text-sm text-red-800 dark:text-red-200"
        >
            <p v-for="message in errors" :key="message">{{ message }}</p>
        </div>
        <div
            v-if="warnings.length"
            class="rounded-lg border border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/40 px-4 py-3 text-sm text-amber-900 dark:text-amber-200"
        >
            <p v-for="message in warnings" :key="message">{{ message }}</p>
        </div>
    </div>
</template>