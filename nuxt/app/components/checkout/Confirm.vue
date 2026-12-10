<script setup lang="ts">
import type { CheckoutOrderConfirmDTO } from '~/types/pages/checkout'

defineProps<{ order?: CheckoutOrderConfirmDTO['order'] }>()
</script>

<template>
    <div class="mx-auto max-w-xl px-4 py-20 text-center">
        <template v-if="order">
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-gray-100 sm:text-3xl">
                Заказ № {{ order.ACCOUNT_NUMBER }} оформлен
            </h1>
            <p class="mt-3 text-gray-600 dark:text-gray-400">Спасибо за покупку.</p>
        </template>
        <template v-else>
            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-gray-100 sm:text-3xl">Заказ не найден</h1>
            <p class="mt-3 text-gray-600 dark:text-gray-400">Проверьте ссылку или откройте список заказов в личном кабинете.</p>
        </template>

        <UButton to="/" size="lg" class="mt-8">На главную</UButton>
    </div>
</template>