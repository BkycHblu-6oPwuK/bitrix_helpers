import type { InjectionKey, UnwrapNestedRefs } from 'vue'
import type { ErrorItem } from '~/types/api'
import type { PageData } from '~/types/page'
import type {
    CheckoutBlockMessages,
    CheckoutDTO,
    CheckoutFieldErrors,
    CheckoutLocationInput,
    CheckoutPageDTO,
    OrderConfirmResponse,
} from '~/types/pages/checkout'

export interface CheckoutPageOptions {
    /** Требовать согласие с правилами перед созданием заказа (по умолчанию да) */
    requireRules?: boolean
}

export type ExtraParams = Record<string, string | number>

export interface MutateOptions {
    /** Одинаковый ключ у ещё не начатых запросов даёт один запрос: он прочитает актуальную форму при отправке */
    key?: string
    /** Показывать ошибку всплывающим сообщением (по умолчанию да) */
    toast?: boolean
}

export type ApiOutcome<T> = { ok: true, data: T } | { ok: false, message: string, errors: ErrorItem[] }

/** Запрос, после которого состояние оформления заменяется ответом сервера (refresh, корзина, купон) */
export type CheckoutMutate = (
    path: string,
    extra?: ExtraParams | (() => ExtraParams),
    options?: MutateOptions
) => Promise<ApiOutcome<CheckoutPageDTO>>

/** Свойства формы на момент отправки запроса: по ним определяется, что пользователь изменил, пока шёл запрос */
export interface Snapshot {
    properties: Record<string, string>
    comment: string
    rules: boolean
}

export type CheckoutPageContext = UnwrapNestedRefs<ReturnType<typeof createCheckoutPage>>

const CHECKOUT_PAGE_KEY: InjectionKey<CheckoutPageContext> = Symbol('checkoutPage')

/**
 * Страница оформления заказа. Всё состояние живёт в экземпляре, который создаёт и раздаёт корневой компонент
 * страницы ({@link provideCheckoutPage}); потомки берут его через {@link useCheckoutPage}. Глобального стора нет.
 *
 * Запросы выполняются по одному ({@link createSerialQueue}), правки формы, сделанные пока шёл запрос,
 * не затираются его ответом.
 */
export function createCheckoutPage(initial: CheckoutPageDTO, options: CheckoutPageOptions = {}) {
    const requireRules = options.requireRules ?? true

    const checkout = ref<CheckoutDTO | null>(initial.checkout ?? null)
    const blockErrors = ref<CheckoutBlockMessages>(initial.blockErrors ?? {})
    const blockWarnings = ref<CheckoutBlockMessages>(initial.blockWarnings ?? {})
    const fieldErrors = ref<CheckoutFieldErrors>({})
    const submitting = ref(false)
    const inFlight = ref(0)
    const pendingLocation = ref<CheckoutLocationInput | null>(null)
    const queue = createSerialQueue()

    const loading = computed(() => inFlight.value > 0)
    const isEmpty = computed(() => !checkout.value || checkout.value.items.length === 0)

    /** Выполняет запрос с формой оформления. Состояние не меняет: это делает вызывающий. */
    function request<T>(
        path: string,
        extra?: ExtraParams | (() => ExtraParams),
        options: MutateOptions = {},
        onSuccess?: (data: T, sent: Snapshot) => void
    ): Promise<ApiOutcome<T>> {
        return queue.enqueue(async (): Promise<ApiOutcome<T>> => {
            const state = checkout.value
            if (!state) return fail('Корзина пуста', [], options)

            const sentLocation = pendingLocation.value
            const sent = snapshot(state)
            inFlight.value++
            try {
                const res = await useApiFetch<PageData<T>>(path, {
                    method: 'post',
                    contentType: 'form',
                    body: buildOrderParams(state, {
                        location: sentLocation,
                        extra: typeof extra === 'function' ? extra() : extra,
                    }),
                })
                // локация передана серверу и учтена в заказе; если пользователь уже выбрал другую — она остаётся
                if (pendingLocation.value === sentLocation) pendingLocation.value = null

                const data = res.data.page
                onSuccess?.(data, sent)

                return { ok: true, data }
            } catch (e) {
                const errors = ((e as { errors?: ErrorItem[] }).errors ?? [])

                return fail((e as Error).message || 'Ошибка запроса', errors, options)
            } finally {
                inFlight.value--
            }
        }, options.key)
    }

    function fail(message: string, errors: ErrorItem[], options: MutateOptions): ApiOutcome<never> {
        if (options.toast !== false) useToast().error({ message })

        return { ok: false, message, errors }
    }

    const mutate: CheckoutMutate = (path, extra, options) =>
        request<CheckoutPageDTO>(path, extra, options, (page, sent) => applyPage(page, sent))

    /** Ответ сервера заменяет состояние, но правки пользователя, сделанные пока шёл запрос, сохраняются. */
    function applyPage(page: CheckoutPageDTO, sent: Snapshot) {
        const current = checkout.value
        const next = page.checkout ?? null

        if (next && current) mergeLocalEdits(next, current, sent)

        checkout.value = next
        blockErrors.value = page.blockErrors ?? {}
        blockWarnings.value = page.blockWarnings ?? {}
    }

    const refresh = () => mutate('/checkout/refresh', undefined, { key: 'refresh' })

    const person = useCheckoutPersonType(checkout, refresh)
    const delivery = useCheckoutDelivery(checkout, refresh)
    const payment = useCheckoutPayment(checkout, refresh)
    const basket = useCheckoutBasket(checkout, mutate)
    const coupon = useCheckoutCoupon(checkout, mutate)
    const location = useCheckoutLocation(checkout, (value) => { pendingLocation.value = value }, refresh)

    /** Значение свойства заказа. Пересчёт не запускается: для большинства свойств он не нужен. */
    function setProperty(code: string, value: string | string[]) {
        setCheckoutProperty(checkout.value, code, value)

        if (fieldErrors.value[code]) {
            const { [code]: _removed, ...rest } = fieldErrors.value
            fieldErrors.value = rest
        }
    }

    /** Свойства, от которых зависит расчёт доставки (индекс), пересчитывают заказ, когда пользователь закончил ввод. */
    function commitProperty(code: string) {
        if (getCheckoutProperty(checkout.value, code)?.isZip) return refresh()
    }

    function setComment(value: string) {
        if (checkout.value) checkout.value.comment = value
    }

    function setRules(checked: boolean) {
        if (!checkout.value) return
        checkout.value.rules.checked = checked

        if (checked && fieldErrors.value[RULES_ERROR_KEY]) {
            const { [RULES_ERROR_KEY]: _removed, ...rest } = fieldErrors.value
            fieldErrors.value = rest
        }
    }

    /**
     * Создание заказа. Форма проверяется на клиенте, затем заказ создаётся на сервере; при успехе открывается
     * страница подтверждения, при ошибке сообщения остаются в blockErrors.
     *
     * @returns true, если заказ создан
     */
    async function submit(): Promise<boolean> {
        if (!checkout.value || submitting.value) return false

        const errors = validateCheckout(checkout.value, { requireRules })
        fieldErrors.value = errors
        if (Object.keys(errors).length > 0) {
            useToast().error({ message: 'Проверьте заполнение формы' })

            return false
        }

        submitting.value = true
        try {
            const outcome = await request<OrderConfirmResponse>('/checkout/create', undefined, { toast: false })

            if (!outcome.ok) {
                blockErrors.value = groupByCode(outcome.errors, outcome.message)
                useToast().error({ message: outcome.message })

                return false
            }

            blockErrors.value = {}
            const { orderId } = outcome.data
            await navigateTo({ path: '/checkout', query: orderId ? { ORDER_ID: String(orderId) } : undefined })

            return true
        } finally {
            submitting.value = false
        }
    }

    return {
        checkout,
        isEmpty,
        loading,
        submitting,
        blockErrors,
        blockWarnings,
        fieldErrors,
        requireRules,
        refresh,
        submit,
        setProperty,
        commitProperty,
        setComment,
        setRules,
        person,
        delivery,
        payment,
        basket,
        coupon,
        location,
    }
}

export function snapshot(state: CheckoutDTO): Snapshot {
    return {
        properties: Object.fromEntries(state.properties.map(p => [p.code, JSON.stringify(p.value ?? null)])),
        comment: state.comment ?? '',
        rules: Boolean(state.rules?.checked),
    }
}

/** Переносит в ответ сервера то, что пользователь изменил после отправки запроса. */
export function mergeLocalEdits(next: CheckoutDTO, current: CheckoutDTO, sent: Snapshot) {
    for (const prop of current.properties) {
        const edited = JSON.stringify(prop.value ?? null) !== sent.properties[prop.code]
        if (!edited) continue

        const target = getCheckoutProperty(next, prop.code)
        if (target) target.value = prop.value
    }

    if ((current.comment ?? '') !== sent.comment) next.comment = current.comment
    if (Boolean(current.rules?.checked) !== sent.rules && next.rules) next.rules.checked = current.rules.checked
}

/** Ошибки ответа по блокам: код ошибки — имя блока (PROPERTY, AUTH, ...); без кода — MAIN. */
export function groupByCode(errors: ErrorItem[], fallback: string): CheckoutBlockMessages {
    const result: CheckoutBlockMessages = {}
    for (const error of errors) {
        const block = String(error.code || 'MAIN')
            ; (result[block] ??= []).push(error.message)
    }

    return Object.keys(result).length > 0 ? result : { MAIN: [fallback] }
}

/** Создаёт оформление и делает его доступным потомкам. Вызывать в корне страницы. */
export function provideCheckoutPage(initial: CheckoutPageDTO, options: CheckoutPageOptions = {}) {
    const ctx = reactive(createCheckoutPage(initial, options))
    provide(CHECKOUT_PAGE_KEY, ctx)

    return ctx
}

export function useCheckoutPage(): CheckoutPageContext {
    const ctx = inject(CHECKOUT_PAGE_KEY)
    if (!ctx) {
        throw new Error('useCheckoutPage() вызван вне страницы оформления: нет provideCheckoutPage()')
    }

    return ctx
}
