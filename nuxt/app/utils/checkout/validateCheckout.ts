import type { CheckoutDTO, CheckoutFieldErrors, PropertyDTO } from '~/types/pages/checkout'

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/

/** Ключ ошибки согласия с правилами в результате {@link validateCheckout} */
export const RULES_ERROR_KEY = '__rules'

function isEmpty(value: unknown): boolean {
    if (value == null) return true
    if (Array.isArray(value)) return value.every(isEmpty)

    return String(value).trim() === ''
}

/** Ошибки полей свойств заказа по их коду. Пустой объект — всё в порядке. */
export function validateProperties(properties: PropertyDTO[]): CheckoutFieldErrors {
    const errors: CheckoutFieldErrors = {}

    for (const prop of properties) {
        const value = prop.value
        const text = Array.isArray(value) ? '' : String(value ?? '').trim()

        // чекбокс «Да/Нет»: обязательное свойство должно быть «Да»
        if (prop.type === 'CHECKBOX') {
            if (prop.required && value !== 'Y') errors[prop.code] = `Подтвердите: ${prop.name}`
            continue
        }

        if (isEmpty(value)) {
            if (prop.required) errors[prop.code] = `Заполните поле «${prop.name}»`
            continue
        }

        if (prop.isEmail && !EMAIL_RE.test(text)) {
            errors[prop.code] = 'Некорректный email'
        } else if (prop.isPhone && text.replace(/\D/g, '').length < 10) {
            errors[prop.code] = 'Некорректный номер телефона'
        } else if (prop.minLength > 0 && text.length < prop.minLength) {
            errors[prop.code] = `Минимум ${prop.minLength} символов`
        } else if (prop.maxLength > 0 && text.length > prop.maxLength) {
            errors[prop.code] = `Не больше ${prop.maxLength} символов`
        } else if (prop.pattern && !matchesPattern(prop.pattern, text)) {
            errors[prop.code] = 'Значение не подходит под формат'
        }
    }

    return errors
}

/** Шаблон из настроек Bitrix может быть не JS-совместимым: такой шаблон пропускаем, сервер проверит сам. */
function matchesPattern(pattern: string, text: string): boolean {
    try {
        return new RegExp(pattern).test(text)
    } catch {
        return true
    }
}

/** Проверка формы перед созданием заказа. Согласие с правилами лежит под ключом {@link RULES_ERROR_KEY}. */
export function validateCheckout(checkout: CheckoutDTO, options: { requireRules?: boolean } = {}): CheckoutFieldErrors {
    const errors = validateProperties(checkout.properties ?? [])

    if (options.requireRules && !checkout.rules?.checked) {
        errors[RULES_ERROR_KEY] = 'Необходимо принять правила'
    }

    return errors
}
