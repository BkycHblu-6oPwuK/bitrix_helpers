<script setup lang="ts">
const ctx = useCheckoutPage()
const types = computed(() => Object.entries(ctx.person.personType?.types ?? {}))
</script>

<template>
    <fieldset v-if="types.length > 1">
        <legend class="sr-only">Тип покупателя</legend>
        <div class="inline-flex rounded-lg bg-gray-100 dark:bg-gray-800 p-1">
            <label v-for="[code, type] in types" :key="code" class="cursor-pointer">
                <input
                    type="radio"
                    name="person-type"
                    class="peer sr-only"
                    :value="code"
                    :checked="ctx.person.personType?.selected === code"
                    @change="ctx.person.setPersonType(code)"
                >
                <span
                    class="block rounded-md px-4 py-1.5 text-sm font-medium text-gray-600 dark:text-gray-400 transition-colors peer-checked:bg-white dark:peer-checked:bg-gray-700 peer-checked:text-gray-900 dark:peer-checked:text-gray-100 peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-primary"
                >
                    <span class="sm:hidden">{{ type.name.mobile || type.name.default }}</span>
                    <span class="hidden sm:inline">{{ type.name.default }}</span>
                </span>
            </label>
        </div>
    </fieldset>
</template>