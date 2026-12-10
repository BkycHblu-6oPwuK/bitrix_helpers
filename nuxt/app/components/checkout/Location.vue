<script setup lang="ts">
import type { LocationItemDTO } from '~/types/location'

/** Поле «Город» с подсказками (combobox) */
const ctx = useCheckoutPage()
const loc = ctx.location

const id = useId()
const listId = `${id}-list`
const active = ref(-1)

const open = computed(() => loc.suggestions.length > 0)
const error = computed(() => (loc.property ? ctx.fieldErrors[loc.property.code] : undefined))

watch(() => loc.suggestions, () => { active.value = -1 })

function pick(item: LocationItemDTO) {
    active.value = -1
    loc.select(item)
}

function onKeydown(e: KeyboardEvent) {
    const count = loc.suggestions.length

    if (e.key === 'Enter') {
        // Enter в поле не отправляет форму
        e.preventDefault()
        const item = loc.suggestions[active.value]
        if (item) pick(item)
    } else if (!count) {
        return
    } else if (e.key === 'ArrowDown') {
        e.preventDefault()
        active.value = (active.value + 1) % count
    } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        active.value = (active.value - 1 + count) % count
    } else if (e.key === 'Escape') {
        loc.clearSuggestions()
    }
}
</script>

<template>
    <div class="relative">
        <label :for="id" class="mb-1.5 block text-sm font-medium text-gray-800 dark:text-gray-200">Город</label>

        <input
            :id="id"
            type="text"
            role="combobox"
            autocomplete="off"
            placeholder="Начните вводить название"
            aria-autocomplete="list"
            :aria-expanded="open"
            :aria-controls="listId"
            :aria-activedescendant="active >= 0 ? `${id}-${active}` : undefined"
            :aria-invalid="error ? 'true' : undefined"
            :class="controlClass(Boolean(error))"
            :value="loc.text"
            @input="loc.input(($event.target as HTMLInputElement).value)"
            @keydown="onKeydown"
            @blur="loc.clearSuggestions()"
        >

        <ul
            v-show="open"
            :id="listId"
            role="listbox"
            class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 py-1 shadow-lg"
        >
            <li
                v-for="(item, index) in loc.suggestions"
                :id="`${id}-${index}`"
                :key="`${item.guid ?? item.code ?? ''}-${index}`"
                role="option"
                :aria-selected="index === active"
                class="cursor-pointer px-3.5 py-2 text-sm text-gray-800 dark:text-gray-200"
                :class="index === active ? 'bg-primary/10' : 'hover:bg-gray-50 dark:hover:bg-gray-800'"
                @mousedown.prevent
                @click="pick(item)"
            >
                {{ item.fullName || item.name }}
            </li>
        </ul>

        <p v-if="loc.searching" class="mt-1.5 text-sm text-gray-500 dark:text-gray-400" aria-live="polite">Ищем…</p>
        <p v-else-if="loc.searchFailed" class="mt-1.5 text-sm text-red-600 dark:text-red-400">
            Не удалось загрузить подсказки. Попробуйте ещё раз.
        </p>
        <p v-if="error" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
    </div>
</template>