<script setup lang="ts">

const ctx = useCheckoutPage()
const options = computed(() => Object.entries(ctx.payment.payments))
</script>

<template>
    <CheckoutMessages :blocks="['PAY_SYSTEM']" />

    <div v-if="options.length" role="radiogroup" aria-label="Способ оплаты" class="space-y-3">
        <CheckoutOption
            v-for="[key, p] in options"
            :key="key"
            name="payment"
            :value="key"
            :checked="key === ctx.payment.activePay"
            :title="p.name"
            :description="p.description"
            :logo="p.logotip"
            @select="ctx.payment.setPaymentId(key)"
        />
    </div>
    <p v-else class="text-sm text-gray-500 dark:text-gray-400">Способы оплаты появятся после выбора доставки.</p>
</template>