<script setup lang="ts">
import type { PropertyDTO } from '~/types/pages/checkout'

/**
 * Свойства заказа. Локация выводится отдельно (CheckoutLocation).
 * address — только адресные свойства (для курьерской доставки), иначе все остальные.
 */
const props = defineProps<{ address?: boolean }>()
const ctx = useCheckoutPage()

const fields = computed(() =>
    (ctx.checkout?.properties ?? []).filter(p => !p.isUtil && !p.isLocation && Boolean(p.isAddress) === Boolean(props.address))
)

const textValue = (value: unknown) => (Array.isArray(value) ? value.join(', ') : String(value ?? ''))

function inputType(p: PropertyDTO) {
    if (p.isEmail) return 'email'
    if (p.isPhone) return 'tel'

    return 'text'
}

const isWide = (p: PropertyDTO) => p.isAddress || p.type.toUpperCase() === 'TEXTAREA'
</script>

<template>
    <div v-if="fields.length" class="grid gap-5 sm:grid-cols-2">
        <CheckoutField
            v-for="p in fields"
            :key="p.code"
            :class="{ 'sm:col-span-2': isWide(p) }"
            :label="p.name"
            :required="p.required"
            :type="inputType(p)"
            :inputmode="p.isPhone ? 'tel' : p.isEmail ? 'email' : undefined"
            :autocomplete="p.isPhone ? 'tel' : p.isEmail ? 'email' : undefined"
            :multiline="p.type.toUpperCase() === 'TEXTAREA'"
            :maxlength="p.maxLength || undefined"
            :error="ctx.fieldErrors[p.code]"
            :model-value="textValue(p.value)"
            @update:model-value="ctx.setProperty(p.code, String($event))"
            @commit="ctx.commitProperty(p.code)"
        />
    </div>
</template>