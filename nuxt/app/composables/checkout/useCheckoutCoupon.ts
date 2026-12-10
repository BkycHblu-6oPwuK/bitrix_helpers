import type { CheckoutDTO } from '~/types/pages/checkout'

/**
 * Промокод в оформлении. Скидка пересчитывается на сервере, ответ — заказ целиком.
 * Ошибка применения не показывается всплывающим сообщением: компонент выводит её рядом с полем.
 */
export function useCheckoutCoupon(checkout: Ref<CheckoutDTO | null>, mutate: CheckoutMutate) {
    const coupon = computed(() => checkout.value?.coupon ?? null)
    const error = ref('')
    const applying = ref(false)

    async function apply(code: string): Promise<boolean> {
        const value = code.trim()
        if (!value) {
            error.value = 'Введите промокод'

            return false
        }

        applying.value = true
        error.value = ''
        const outcome = await mutate('/checkout/coupon/apply', { coupon: value }, { toast: false })
        applying.value = false

        if (!outcome.ok) {
            error.value = outcome.message

            return false
        }

        return true
    }

    async function remove(): Promise<boolean> {
        error.value = ''
        const outcome = await mutate('/checkout/coupon/remove', undefined, { toast: false })
        if (!outcome.ok) error.value = outcome.message

        return outcome.ok
    }

    return { coupon, error, applying, apply, remove }
}
