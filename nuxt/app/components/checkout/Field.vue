<script setup lang="ts">

/** Поле формы: подпись, input / textarea / select и сообщение об ошибке */
const props = defineProps<{
    label: string
    required?: boolean
    error?: string
    type?: string
    inputmode?: 'text' | 'tel' | 'email' | 'numeric'
    autocomplete?: string
    maxlength?: number
    placeholder?: string
    multiline?: boolean
    options?: { value: string | number, label: string }[]
}>()

const model = defineModel<string | number>({ default: '' })
/** Пользователь закончил ввод (blur) */
const emit = defineEmits<{ commit: [] }>()

const id = useId()
const errorId = computed(() => `${id}-error`)
const classes = computed(() => controlClass(Boolean(props.error)))
</script>

<template>
    <div>
        <label :for="id" class="mb-1.5 block text-sm font-medium text-gray-800 dark:text-gray-200">
            {{ label }}<span v-if="required" class="text-gray-400 dark:text-gray-500" aria-hidden="true"> *</span>
        </label>

        <select
            v-if="options"
            :id="id"
            v-model="model"
            :class="classes"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="error ? errorId : undefined"
        >
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>

        <textarea
            v-else-if="multiline"
            :id="id"
            v-model="model"
            rows="3"
            :maxlength="maxlength"
            :placeholder="placeholder"
            :class="classes"
            :aria-required="required || undefined"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="error ? errorId : undefined"
            @blur="emit('commit')"
        />

        <input
            v-else
            :id="id"
            v-model="model"
            :type="type ?? 'text'"
            :inputmode="inputmode"
            :autocomplete="autocomplete"
            :maxlength="maxlength"
            :placeholder="placeholder"
            :class="classes"
            :aria-required="required || undefined"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="error ? errorId : undefined"
            @blur="emit('commit')"
        >

        <p v-if="error" :id="errorId" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
    </div>
</template>