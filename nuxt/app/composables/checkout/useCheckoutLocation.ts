import type { CheckoutDTO, CheckoutLocationInput, PickPointDTO } from '~/types/pages/checkout'
import type { LocationItemDTO } from '~/types/location'

/**
 * Выбор локации в оформлении. Подсказки (DaData или локации Bitrix) приходят из /location/search,
 * выбранная уходит с ближайшим запросом как location[...]. Сервер определяет по ней локацию Bitrix в начале
 * создания заказа и считает доставки для неё в том же запросе.
 *
 * @param setPending запомнить выбранную локацию для ближайшего запроса
 * @param refresh пересчитать заказ
 */
export function useCheckoutLocation(
    checkout: Ref<CheckoutDTO | null>,
    setPending: (location: CheckoutLocationInput | null) => void,
    refresh: () => unknown
) {
    const search = useLocationSearch()

    /** Свойство заказа типа «Местоположение» */
    const property = computed(() => checkout.value?.properties.find(p => p.isLocation) ?? null)

    const cityProperty = computed(() => getCheckoutProperty(checkout.value, 'CITY') ?? null)
    const selectedPvz = computed(() => String(getCheckoutProperty(checkout.value, 'PICKUP_POINT_ID')?.value ?? ''))
    const address = computed(() => String(getCheckoutProperty(checkout.value, 'ADDRESS')?.value ?? ''))
    const displayAddress = computed(() => {
        const city = String(cityProperty.value?.value ?? '')
        return selectedPvz.value && address.value ? `${city}, ${address.value}` : city
    })

    /** Строка в поле ввода: то, что выбрал или набирает пользователь, иначе сохранённый город заказа */
    const text = ref(String(cityProperty.value?.value ?? ''))

    watch(() => cityProperty.value?.value, (value) => {
        // ответ сервера: показываем определённый им город, если пользователь сейчас не вводит
        const city = String(value ?? '')
        if (city && !search.loading.value) text.value = city
    })

    function input(value: string) {
        text.value = value
        search.search(value)
    }

    function setAddress(value: string) {
        setCheckoutProperty(checkout.value, 'ADDRESS', value)
    }

    function setCity(value: string) {
        setCheckoutProperty(checkout.value, 'CITY', value)
    }

    function setPvz(value: string) {
        setCheckoutProperty(checkout.value, 'PICKUP_POINT_ID', value)
    }

    function selectPvz(point: PickPointDTO) {
        setPvz(point.id)
        setAddress(point.address)
        return refresh()
    }

    function select(item: LocationItemDTO) {
        text.value = item.fullName || item.name
        search.clear()
        setPvz('')

        if (item.code && property.value) {
            // локации Bitrix приходят уже с кодом: определять нечего
            property.value.value = item.code
            setPending(null)
        } else {
            setPending({
                address: item.unrestrictedValue || item.fullName,
                city: item.name,
                cityGuid: item.guid ?? undefined,
                postalCode: item.postalCode ?? undefined,
                countryCode: item.countryIso ?? undefined,
            })
        }

        return refresh()
    }

    return {
        property,
        text,
        selectedPvz,
        address,
        displayAddress,
        suggestions: search.items,
        searching: search.loading,
        searchFailed: search.failed,
        input,
        select,
        selectPvz,
        setAddress,
        setCity,
        setPvz,
        clearSuggestions: search.clear,
    }
}
