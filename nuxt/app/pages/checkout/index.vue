<script setup lang="ts">
import type { CheckoutApiResponse, CheckoutOrderConfirmApiResponse } from '~/types/pages/checkout'

const route = useRoute()

/** /checkout?ORDER_ID=123 — страница подтверждения, /checkout — форма оформления */
const orderId = computed(() => {
    const value = route.query.ORDER_ID
    return typeof value === 'string' && value !== '' ? value : null
})

useHead({
    title: () => (orderId.value ? 'Заказ оформлен' : 'Оформление заказа'),
})

const { data: page, error, refresh } = await useAsyncData(
    'checkout-page',
    async () => {
        if (orderId.value) {
            const res = await useApiFetch<CheckoutOrderConfirmApiResponse>(
                `/checkout/get?ORDER_ID=${encodeURIComponent(orderId.value)}`
            )

            return { mode: 'confirm' as const, order: res.data.page.order }
        }

        const res = await useApiFetch<CheckoutApiResponse>('/checkout/get')

        return { mode: 'form' as const, checkout: res.data.page }
    },
    { watch: [orderId] }
)
</script>

<template>
    <div>
        <div v-if="error && !page" class="mx-auto max-w-xl px-4 py-24 text-center">
            <h1 class="text-2xl font-semibold text-gray-900 dark:text-gray-100">Не удалось загрузить оформление</h1>
            <p class="mt-2 text-gray-600 dark:text-gray-400">{{ error.message }}</p>
            <UButton class="mt-6" size="lg" @click="refresh()">Повторить</UButton>
        </div>

        <CheckoutConfirm v-else-if="page?.mode === 'confirm'" :order="page.order" />
        <CheckoutContent v-else-if="page?.mode === 'form'" :initial="page.checkout" />
    </div>
</template>