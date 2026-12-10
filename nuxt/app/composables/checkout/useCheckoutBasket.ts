import type { CheckoutDTO } from '~/types/pages/checkout'

/**
 * Корзина в оформлении. Каждое действие пересчитывает заказ на сервере (итоги, доставки, оплаты),
 * ответ целиком заменяет состояние оформления.
 */
export function useCheckoutBasket(checkout: Ref<CheckoutDTO | null>, mutate: CheckoutMutate) {
    const items = computed(() => checkout.value?.items ?? [])

    const find = (offerId: number) => checkout.value?.items.find(item => item.offerId === offerId)

    function add(offerId: number, quantity = 1) {
        return mutate(`/checkout/basket/add/${offerId}`, { quantity })
    }

    /**
     * Установить количество. Значение сразу видно в интерфейсе; серия быстрых изменений одной позиции
     * даёт один запрос с последним значением (оно читается в момент отправки).
     */
    function setQuantity(offerId: number, quantity: number) {
        if (quantity < 1) return remove(offerId)

        const item = find(offerId)
        if (item) item.quantity = quantity

        return mutate(`/checkout/basket/update/${offerId}`, () => ({ quantity: find(offerId)?.quantity ?? quantity }), {
            key: `basket:${offerId}`,
        })
    }

    function remove(offerId: number) {
        return mutate(`/checkout/basket/remove/${offerId}`)
    }

    function clear() {
        return mutate('/checkout/basket/clear')
    }

    return { items, add, setQuantity, remove, clear }
}
