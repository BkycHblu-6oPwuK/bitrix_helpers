<script setup lang="ts">
const ctx = useCheckoutPage()

const total = computed(() => ctx.checkout?.total)
const rulesError = computed(() => ctx.fieldErrors[RULES_ERROR_KEY])

const deliveryLabel = computed(() => {
    if (!ctx.delivery.selectedDelivery) return 'Выберите способ доставки'

    return total.value && total.value.delivery > 0 ? total.value.deliveryFormatted : 'Бесплатно'
})
</script>

<template>
    <div class="relative overflow-hidden rounded-xl bg-gray-50 dark:bg-gray-800/50 p-5 ring-1 ring-gray-200 dark:ring-gray-800" :aria-busy="ctx.loading">
        <div v-if="ctx.loading" class="absolute inset-x-0 top-0 h-0.5 animate-pulse bg-primary" />

        <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Ваш заказ</h2>

        <div class="mt-5">
            <CheckoutBasket />
        </div>

        <div class="mt-5 border-t border-gray-200 dark:border-gray-700 pt-5">
            <CheckoutCoupon />
        </div>

        <dl v-if="total" class="mt-5 space-y-2 border-t border-gray-200 dark:border-gray-700 pt-5 text-sm tabular-nums">
            <div class="flex justify-between gap-4">
                <dt class="text-gray-600 dark:text-gray-400">Товары ({{ total.quantity }})</dt>
                <dd class="text-gray-900 dark:text-gray-100">{{ total.basketWithoutDiscountFormatted }}</dd>
            </div>
            <div v-if="total.discount > 0" class="flex justify-between gap-4">
                <dt class="text-gray-600 dark:text-gray-400">Скидка</dt>
                <dd class="text-primary">−{{ total.discountFormatted }}</dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-gray-600 dark:text-gray-400">Доставка</dt>
                <dd class="text-right text-gray-900 dark:text-gray-100">{{ deliveryLabel }}</dd>
            </div>
            <div class="flex items-baseline justify-between gap-4 border-t border-gray-200 dark:border-gray-700 pt-3">
                <dt class="text-base font-semibold text-gray-900 dark:text-gray-100">Итого</dt>
                <dd class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ total.totalFormatted }}</dd>
            </div>
        </dl>

        <div v-if="ctx.requireRules && ctx.checkout" class="mt-5">
            <label class="flex cursor-pointer items-start gap-3 text-sm text-gray-700 dark:text-gray-300">
                <input
                    type="checkbox"
                    class="mt-0.5 size-4 shrink-0 accent-[var(--ui-primary)]"
                    :checked="Boolean(ctx.checkout.rules?.checked)"
                    :aria-invalid="rulesError ? 'true' : undefined"
                    @change="ctx.setRules(($event.target as HTMLInputElement).checked)"
                >
                <span>
                    Я принимаю
                    <NuxtLink to="/rules" target="_blank" class="underline underline-offset-2 hover:text-primary">
                        условия оформления заказа
                    </NuxtLink>
                </span>
            </label>
            <p v-if="rulesError" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ rulesError }}</p>
        </div>

        <UButton type="submit" size="xl" block class="mt-5" :loading="ctx.submitting">
            {{ ctx.submitting ? 'Оформляем заказ…' : 'Оформить заказ' }}
        </UButton>
    </div>
</template>