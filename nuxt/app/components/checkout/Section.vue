<script setup lang="ts">
defineProps<{ title: string }>()
</script>

<template>
    <section class="py-8 first:pt-0 last:pb-0">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ title }}</h2>
        <div class="mt-5 space-y-5">
            <slot />
        </div>
    </section>
</template>