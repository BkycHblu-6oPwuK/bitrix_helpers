/**
 * Очередь запросов: выполняются строго по одному, чтобы ответ более раннего запроса не затёр
 * результат более позднего. Задача с тем же ключом, ещё не начатая, не ставится повторно: она прочитает
 * актуальное состояние формы в момент запуска, поэтому серия быстрых изменений даёт один пересчёт.
 */
export function createSerialQueue() {
    let tail: Promise<unknown> = Promise.resolve()
    const waiting = new Map<string, Promise<unknown>>()

    /**
     * @returns результат задачи; для пропущенной (уже стоящей в очереди) — результат стоящей
     */
    function enqueue<T>(task: () => Promise<T>, key?: string): Promise<T> {
        if (key && waiting.has(key)) {
            return waiting.get(key) as Promise<T>
        }

        const run = tail.then(() => {
            if (key) waiting.delete(key)

            return task()
        })
        tail = run.catch(() => undefined)

        if (key) waiting.set(key, run)

        return run
    }

    return { enqueue }
}
