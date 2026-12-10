import type { LocationItemDTO, LocationSearchDTO } from '~/types/location'

export interface LocationSearchOptions {
    /** Минимальная длина запроса: короче — подсказки не запрашиваются (по умолчанию 2) */
    minLength?: number
    /** Задержка перед запросом после ввода, мс (по умолчанию 300) */
    delay?: number
}

/**
 * Подсказки локаций: GET /location/search?query=. Состояние живёт в экземпляре, глобального стора нет.
 * Поздний ответ на устаревший запрос отбрасывается.
 */
export function useLocationSearch(options: LocationSearchOptions = {}) {
    const minLength = options.minLength ?? 2
    const delay = options.delay ?? 300

    const items = ref<LocationItemDTO[]>([])
    const loading = ref(false)
    const failed = ref(false)

    let latest = ''

    async function load(query: string) {
        loading.value = true
        failed.value = false
        try {
            const res = await useApiFetch<LocationSearchDTO>('/location/search', { query: { query } })
            // пока шёл запрос, пользователь мог изменить строку
            if (query === latest) {
                items.value = res.data?.items ?? []
            }
        } catch {
            if (query === latest) {
                items.value = []
                failed.value = true
            }
        } finally {
            if (query === latest) loading.value = false
        }
    }

    const debouncedLoad = debounce(load, delay)

    /** Вызывать при вводе: короткий запрос очищает подсказки, длинный запрашивает их с задержкой. */
    function search(query: string) {
        const value = query.trim()
        latest = value

        if (value.length < minLength) {
            items.value = []
            loading.value = false
            failed.value = false

            return
        }

        debouncedLoad(value)
    }

    function clear() {
        latest = ''
        items.value = []
        loading.value = false
        failed.value = false
    }

    return { items, loading, failed, search, clear }
}
