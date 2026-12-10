<script setup lang="ts">
import type { CheckoutPageDTO } from '~/types/pages/checkout'

/** Корень оформления: создаёт состояние и раздаёт его потомкам через provide */
const props = defineProps<{ initial: CheckoutPageDTO }>()

const ctx = provideCheckoutPage(props.initial)

async function onSubmit() {
    const created = await ctx.submit()
    if (created) return

    // к первому полю с ошибкой
    await nextTick()
    document.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus()
}
</script>

<template>
    <div class="mx-auto w-full max-w-6xl px-4 py-8 lg:py-12">
        <h1 class="text-2xl font-semibold tracking-tight text-gray-900 dark:text-gray-100 sm:text-3xl">Оформление заказа</h1>

        <CheckoutEmpty v-if="ctx.isEmpty" />

        <form v-else novalidate @submit.prevent="onSubmit">
            <CheckoutMessages :blocks="['AUTH', 'MAIN']" class="mt-6" />

            <div class="mt-8 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_24rem] lg:gap-14">
                <div class="divide-y divide-gray-200 dark:divide-gray-800">
                    <CheckoutSection title="Покупатель">
                        <CheckoutPersonType />
                        <CheckoutMessages :blocks="['PROPERTY']" />
                        <CheckoutProperties />
                    </CheckoutSection>

                    <CheckoutSection title="Доставка">
                        <CheckoutDelivery />
                    </CheckoutSection>

                    <CheckoutSection title="Оплата">
                        <CheckoutPayment />
                    </CheckoutSection>

                    <CheckoutSection title="Комментарий к заказу">
                        <CheckoutField
                            label="Комментарий"
                            multiline
                            :maxlength="500"
                            :model-value="ctx.checkout?.comment ?? ''"
                            @update:model-value="ctx.setComment(String($event))"
                        />
                    </CheckoutSection>
                </div>

                <aside class="lg:sticky lg:top-6">
                    <CheckoutSummary />
                </aside>
            </div>
        </form>
    </div>
</template>