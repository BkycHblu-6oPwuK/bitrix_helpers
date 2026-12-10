import type { CheckoutDTO, DeliveryDTO } from '~/types/pages/checkout'

/**
 * Логика доставки в оформлении заказа: выбранный способ, флаги типа доставки,
 * доп. услуги и методы их изменения.
 */
export function useCheckoutDelivery(checkout: Ref<CheckoutDTO | null>, refresh: () => void) {
    const delivery = computed(() => checkout.value?.delivery)

    const selectedDelivery = computed<DeliveryDTO | null>(() => {
        if (!checkout.value?.delivery) return null
        const selectedId = checkout.value.delivery.selectedId
        return checkout.value.delivery.deliveries[selectedId] || null
    })

    const isStoreDelivery = computed(() => selectedDelivery.value?.isStoreDelivery || false)
    const isCourierDelivery = computed(() => selectedDelivery.value?.isCourier || false)
    const isPickupDelivery = computed(() => selectedDelivery.value?.isPickup || false)
    const extraServices = computed(() => selectedDelivery.value?.extraServices || [])

    /**
     * Установка выбранного способа доставки
     */
    const setDeliveryId = (deliveryId: string | number) => {
        if (checkout.value?.delivery) {
            checkout.value.delivery.selectedId = Number(deliveryId)
            refresh()
        }
    }

    /**
     * Установка выбранного магазина
     */
    const setStore = (storeId: number) => {
        if (checkout.value?.delivery) {
            checkout.value.delivery.storeSelectedId = storeId
        }
    }

    /**
     * Установка значения дополнительной услуги
     */
    const setExtraServiceValue = (serviceId: string, value: string | number) => {
        const service = selectedDelivery.value?.extraServices?.find(s => s.id === serviceId)
        if (service) {
            service.value = value
        }
    }

    return {
        delivery,
        selectedDelivery,
        isStoreDelivery,
        isCourierDelivery,
        isPickupDelivery,
        extraServices,
        setDeliveryId,
        setStore,
        setExtraServiceValue,
    }
}
