<script setup lang="ts">
/** Карточка-радио для способа доставки, оплаты, магазина */
const props = defineProps<{
    name: string
    value: string | number
    checked: boolean
    title: string
    description?: string
    aside?: string
    logo?: string
}>()

const emit = defineEmits<{ select: [] }>()

/** Описания приходят из админки Bitrix и могут содержать разметку: выводим как текст */
const plain = computed(() => props.description?.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim())
</script>

<template>
    <label
        class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-300 dark:border-gray-700 p-4 transition-colors hover:border-gray-400 dark:hover:border-gray-600 has-[:checked]:border-primary has-[:checked]:bg-primary/10 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary/40"
    >
        <input
            type="radio"
            class="mt-1 size-4 shrink-0 accent-[var(--ui-primary)]"
            :name="name"
            :value="value"
            :checked="checked"
            @change="emit('select')"
        >
        <img v-if="logo" :src="logo" alt="" class="h-6 w-auto max-w-12 shrink-0 object-contain" loading="lazy">
        <span class="min-w-0 flex-1">
            <span class="block font-medium text-gray-900 dark:text-gray-100">{{ title }}</span>
            <span v-if="plain" class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{{ plain }}</span>
            <slot />
        </span>
        <span v-if="aside" class="shrink-0 text-sm font-medium tabular-nums text-gray-900 dark:text-gray-100">{{ aside }}</span>
    </label>
</template>