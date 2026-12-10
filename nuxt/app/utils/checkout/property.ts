import type { CheckoutDTO, PropertyDTO } from '~/types/pages/checkout'

export function getCheckoutProperty(
	checkout: CheckoutDTO | null | undefined,
	code: string
): PropertyDTO | undefined {
	return checkout?.properties.find(property => property.code === code)
}

export function setCheckoutProperty(
	checkout: CheckoutDTO | null | undefined,
	code: string,
	value: string | string[]
): boolean {
	const property = getCheckoutProperty(checkout, code)
	if (!property) return false

	property.value = value
	return true
}
