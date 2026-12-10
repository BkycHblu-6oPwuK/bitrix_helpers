/** Общие классы полей оформления: input, textarea, select и поле выбора локации выглядят одинаково (светлая и тёмная тема) */
export function controlClass(invalid = false): string[] {
    return [
        'block w-full rounded-lg border bg-white px-3.5 py-2.5 text-base text-gray-900 placeholder:text-gray-400 sm:text-sm',
        'dark:bg-gray-900 dark:text-gray-100 dark:placeholder:text-gray-500 dark:[color-scheme:dark]',
        'focus:outline-none focus-visible:ring-2',
        invalid
            ? 'border-red-500 focus-visible:ring-red-500/30 dark:border-red-400 dark:focus-visible:ring-red-400/30'
            : 'border-gray-300 hover:border-gray-400 focus-visible:border-primary focus-visible:ring-primary/30 dark:border-gray-700 dark:hover:border-gray-600',
    ]
}