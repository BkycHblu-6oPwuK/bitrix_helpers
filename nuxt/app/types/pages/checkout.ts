/**
 * Типы оформления заказа
 * Зеркалят DTO бэкенда: beeralex.api/lib/Domain/Checkout/DTO
 */

import type { PageData } from "../page"

export interface CheckoutItemDTO {
    id: number
    code: string
    offerId: number
    productId: number
    name: string
    quantity: number
    price: number
    priceFormatted: string
    oldPrice: number
    oldPriceFormatted: string
    fullPrice: number
    fullPriceFormatted: string
    fullOldPrice: number
    fullOldPriceFormatted: string
    discountPercent: number
    canBuy: boolean
    url: string
    pictureSrc: string
    article: string
}

export interface DeliveryDTO {
    id: number
    code: string
    name: string
    ownName: string
    description: string
    currency: string
    sort: number
    extraServices: ExtraServiceDTO[]
    isStoreDelivery: boolean
    isCourier: boolean
    isPickup: boolean
    logotip: string
    isSelected: boolean
    storeList: StoreDTO[]
    pvzPoints: PickPointDTO[]
    price: number
    priceFormatted: string
    deliveryPeriod: string
}

export interface PickPointDTO {
    id: string
    city: string
    name: string
    location: { latitude: number | null; longitude: number | null }
    fitting: boolean
    cash: boolean
    metro: string
    address: string
    postIndex: string
    addressComment: string
    station: string
    phone: string
    schedule: string
    weight: { min: number | null; max: number | null }
}

export interface ExtraServiceDTO {
    id: string
    title: string
    price: number
    priceFormatted: string
    value: string | number | null
    values: ExtraServiceValueDTO[]
}

export interface ExtraServiceValueDTO {
    id: number
    title: string
    price: number
    priceFormatted: string
}

export interface StoreDTO {
    id: number
    title: string
    address: string
    phone: string
    schedule: string
    coordinates: number[]
}

export interface PaymentDTO {
    id: number
    name: string
    description: string
    logotip: string
}

export interface PersonTypeItemDTO {
    name: {
        default: string
        mobile: string
    }
    checked: boolean
}

export interface PropertyDTO {
    id: number
    code: string
    name: string
    type: string
    value: any
    required: boolean
    pattern: string
    isZip: boolean
    isLocation: boolean
    isPhone: boolean
    isEmail: boolean
    isAddress: boolean
    isUtil: boolean
    minLength: number
    maxLength: number
    multiple: boolean
}

export interface CheckoutDeliveryDTO {
    message: string
    deliveries: Record<string, DeliveryDTO>
    minDeliveryPrice: number
    minDeliveryPriceFormatted: string
    selectedId: number
    storeSelectedId: number
}

export interface CheckoutTotalDTO {
    basket: number
    basketFormatted: string
    basketWithoutDiscount: number
    basketWithoutDiscountFormatted: string
    delivery: number
    deliveryFormatted: string
    discount: number
    discountFormatted: string
    total: number
    totalFormatted: string
    quantity: number
    positionQuantity: number
}

export interface CheckoutPersonTypeDTO {
    selected: string
    oldPersonType: string
    types: Record<string, PersonTypeItemDTO>
}

export interface CheckoutCouponDTO {
    value: string
    isVerified: boolean
    discount: number
    discountFormatted: string
}

export interface PropIdsMap {
    personType: string
    personTypeOld: string
    paySystem: string
    delivery: string
    profileId: string
    profileChange: string
    extraServices: string
    locationType: string
    locationModeSteps: string
    comment: string
    payments: Record<string, number>
    personTypes: Record<string, number>
    properties: Record<string, string>
    shopId: string
    postCodeChanged: string
}

export interface CheckoutDTO {
    items: CheckoutItemDTO[]
    total: CheckoutTotalDTO
    activePay: string
    payments: Record<string, PaymentDTO>
    delivery: CheckoutDeliveryDTO
    comment: string
    properties: PropertyDTO[]
    personType: CheckoutPersonTypeDTO
    profileId: string
    propIdsMap: PropIdsMap
    rules: { checked: boolean }
    coupon: CheckoutCouponDTO | null
    signedParameters: string
    siteId: string
    isAuthorized: boolean
}

/** Сообщения штатного компонента оформления по блокам: AUTH, REGION, DELIVERY, PAY_SYSTEM, PROPERTY, MAIN */
export type CheckoutBlockMessages = Record<string, string[]>

/**
 * Ответ get, refresh и действий с корзиной и купоном (data.page).
 * checkout = null — корзина опустела, заказ собрать нельзя.
 */
export interface CheckoutPageDTO {
    checkout: CheckoutDTO | null
    isBasketEmpty?: boolean
    blockErrors?: CheckoutBlockMessages
    blockWarnings?: CheckoutBlockMessages
}
export type CheckoutApiResponse = PageData<CheckoutPageDTO>

/** Ответ создания заказа (data.page). Ошибки приходят ошибками ответа API, а не полем. */
export interface OrderConfirmResponse {
    redirectUrl?: string
    /** Номер заказа (ACCOUNT_NUMBER), с ним открывается страница подтверждения: /checkout?ORDER_ID= */
    orderId?: string | number
}
export type OrderConfirmApiResponse = PageData<OrderConfirmResponse>

/** Страница подтверждения: GET /checkout/get?ORDER_ID= (минимум полей заказа Bitrix, остальные не используются) */
export interface CheckoutOrderConfirmDTO {
    order?: {
        ID: number | string
        ACCOUNT_NUMBER: string
        [field: string]: unknown
    }
}
export type CheckoutOrderConfirmApiResponse = PageData<CheckoutOrderConfirmDTO>

/**
 * Выбранная в подсказках локация. Уходит в запрос как location[...]: сервер определяет по адресу локацию Bitrix
 * в начале создания заказа и считает доставки для неё в том же запросе.
 */
export interface CheckoutLocationInput {
    address: string
    city?: string
    cityGuid?: string
    postalCode?: string
    countryCode?: string
}

/** Ошибки полей формы по коду свойства заказа */
export type CheckoutFieldErrors = Record<string, string>
