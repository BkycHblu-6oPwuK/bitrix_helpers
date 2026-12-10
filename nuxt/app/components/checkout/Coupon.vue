<script setup lang="ts">

const { coupon } = useCheckoutPage()

const code = ref('')
const applied = computed(() => (coupon.coupon?.value && coupon.coupon.isVerified ? coupon.coupon : null))

async function apply() {
    if (await coupon.apply(code.value)) code.value = ''
}
</script>

<template>
    <div>
        <div v-if="applied" class="flex items-center justify-between gap-3 text-sm">
            <p class="text-gray-700 dark:text-gray-300">
                Промокод <span class="font-medium text-gray-900 dark:text-gray-100">{{ applied.value }}</span>
                <span v-if="applied.discount > 0" class="text-primary">, скидка {{ applied.discountFormatted }}</span>
            </p>
            <button
                type="button"
                class="shrink-0 text-gray-500 dark:text-gray-400 underline underline-offset-2 hover:text-red-600 dark:hover:text-red-400 focus-visible:outline-2 focus-visible:outline-primary"
                @click="coupon.remove()"
            >
                Убрать
            </button>
        </div>

        <template v-else>
            <label for="checkout-coupon" class="mb-1.5 block text-sm font-medium text-gray-800 dark:text-gray-200">Промокод</label>
            <div class="flex gap-2">
                <input
                    id="checkout-coupon"
                    v-model="code"
                    type="text"
                    autocomplete="off"
                    :class="controlClass(Boolean(coupon.error))"
                    :aria-invalid="coupon.error ? 'true' : undefined"
                    aria-describedby="checkout-coupon-error"
                    @keydown.enter.prevent="apply"
                >
                <UButton type="button" color="neutral" variant="outline" size="lg" class="shrink-0" :loading="coupon.applying" @click="apply">
                    Применить
                </UButton>
            </div>
            <p v-if="coupon.error" id="checkout-coupon-error" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ coupon.error }}</p>
        </template>
    </div>
</template>