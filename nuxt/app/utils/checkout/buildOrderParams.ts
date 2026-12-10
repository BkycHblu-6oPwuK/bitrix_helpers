import type { CheckoutDTO, CheckoutLocationInput } from '~/types/pages/checkout'

export interface OrderParamsOptions {
    /** Выбранная в подсказках локация, которую сервер ещё не определил: уходит как location[...] */
    location?: CheckoutLocationInput | null
    /** Параметры действия: offerId, quantity, coupon и т.п. Добавляются последними и могут переопределить поля формы */
    extra?: Record<string, string | number>
}

/**
 * Параметры формы оформления для запросов refresh/create и действий с корзиной и купоном.
 * Имена полей отдаёт сервер (checkout.propIdsMap), поэтому клиент не знает ORDER_PROP_<ID> и т.п.
 * Чистая функция: ничего не меняет в состоянии.
 */
export function buildOrderParams(checkout: CheckoutDTO, options: OrderParamsOptions = {}): URLSearchParams {
    const params = new URLSearchParams()
    const { propIdsMap, personType, delivery, properties, activePay } = checkout
    const propNames = propIdsMap.properties ?? {}

    // Подписанные параметры компонента: по ним ajax.php восстанавливает настройки
    params.append('signedParamsString', checkout.signedParameters)

    if (propIdsMap.profileId) {
        params.append(propIdsMap.profileId, String(checkout.profileId ?? ''))
    }

    // Тип плательщика: сервер отдаёт числовой id в personTypes
    params.append(propIdsMap.personType, String(propIdsMap.personTypes?.[personType.selected] ?? ''))
    params.append(propIdsMap.personTypeOld, String(propIdsMap.personTypes?.[personType.oldPersonType] ?? ''))

    // Свойства заказа. Многозначные уходят как name[]
    for (const prop of properties ?? []) {
        const name = propNames[prop.code]
        if (!name) continue

        if (prop.multiple && Array.isArray(prop.value)) {
            for (const value of prop.value) {
                params.append(`${name}[]`, String(value ?? ''))
            }
        } else {
            params.append(name, prop.value == null ? '' : String(prop.value))
        }
    }

    if (propIdsMap.comment) {
        params.append(propIdsMap.comment, checkout.comment ?? '')
    }

    if (activePay && propIdsMap.payments?.[activePay]) {
        params.append(propIdsMap.paySystem, String(propIdsMap.payments[activePay]))
    }

    params.append(propIdsMap.delivery, String(delivery.selectedId))

    // Дополнительные услуги выбранной доставки
    const selected = delivery.deliveries?.[delivery.selectedId]
    for (const service of selected?.extraServices ?? []) {
        if (service.value) {
            params.append(`${propIdsMap.extraServices}[${delivery.selectedId}][${service.id}]`, String(service.value))
        }
    }

    // Пункт самовывоза
    if (delivery.storeSelectedId > 0) {
        params.append(propIdsMap.shopId, String(delivery.storeSelectedId))
    }

    // Согласие с правилами: сервер отражает его обратно в checkout.rules
    params.append('rules', String(Boolean(checkout.rules?.checked)))

    // API работает с кодами локаций: без этого штатный компонент примет код за ID
    if (propIdsMap.locationType) {
        params.append(propIdsMap.locationType, 'code')
    }

    appendLocation(params, options.location)

    for (const [name, value] of Object.entries(options.extra ?? {})) {
        params.set(name, String(value))
    }

    return params
}

function appendLocation(params: URLSearchParams, location?: CheckoutLocationInput | null): void {
    if (!location?.address) return

    const fields: Array<[keyof CheckoutLocationInput, string | undefined]> = [
        ['address', location.address],
        ['city', location.city],
        ['cityGuid', location.cityGuid],
        ['postalCode', location.postalCode],
        ['countryCode', location.countryCode],
    ]
    for (const [name, value] of fields) {
        if (value) params.append(`location[${name}]`, value)
    }
}
