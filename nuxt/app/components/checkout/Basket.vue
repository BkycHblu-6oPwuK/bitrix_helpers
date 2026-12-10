<script setup lang="ts">
const { basket } = useCheckoutPage()
</script>

<template>
    <ul class="divide-y divide-gray-200 dark:divide-gray-700">
        <li v-for="item in basket.items" :key="item.id" class="flex gap-4 py-4 first:pt-0 last:pb-0">
            <NuxtLink :to="item.url" class="size-16 shrink-0 overflow-hidden rounded-md bg-gray-200/60 dark:bg-gray-800">
                <img v-if="item.pictureSrc" :src="item.pictureSrc" :alt="item.name" loading="lazy" class="size-full object-cover">
            </NuxtLink>

            <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-2">
                    <NuxtLink :to="item.url" class="line-clamp-2 text-sm font-medium text-gray-900 dark:text-gray-100 hover:underline">
                        {{ item.name }}
                    </NuxtLink>
                    <button
                        type="button"
                        class="-m-1 rounded p-1 text-gray-400 dark:text-gray-500 hover:text-red-600 dark:hover:text-red-400 focus-visible:outline-2 focus-visible:outline-primary"
                        :aria-label="`Удалить: ${item.name}`"
                        @click="basket.remove(item.offerId)"
                    >
                        <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                            <path d="M4 5.5h12M8 5.5V4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v1.5M5.5 5.5l.7 10a1 1 0 0 0 1 .9h5.6a1 1 0 0 0 1-.9l.7-10" />
                        </svg>
                    </button>
                </div>

                <p v-if="item.article" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Арт. {{ item.article }}</p>
                <p v-if="!item.canBuy" class="mt-1 text-xs text-red-600 dark:text-red-400">Товара нет в наличии</p>

                <div class="mt-2 flex items-end justify-between gap-2">
                    <div class="inline-flex items-center rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900" role="group" :aria-label="`Количество: ${item.name}`">
                        <button
                            type="button"
                            class="size-8 rounded-l-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 disabled:text-gray-300 dark:disabled:text-gray-600 disabled:hover:bg-transparent focus-visible:outline-2 focus-visible:outline-primary"
                            aria-label="Уменьшить количество"
                            :disabled="item.quantity <= 1"
                            @click="basket.setQuantity(item.offerId, item.quantity - 1)"
                        >
                            −
                        </button>
                        <span class="min-w-8 text-center text-sm tabular-nums" aria-live="polite">{{ item.quantity }}</span>
                        <button
                            type="button"
                            class="size-8 rounded-r-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 focus-visible:outline-2 focus-visible:outline-primary"
                            aria-label="Увеличить количество"
                            @click="basket.setQuantity(item.offerId, item.quantity + 1)"
                        >
                            +
                        </button>
                    </div>

                    <div class="text-right tabular-nums">
                        <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ item.fullPriceFormatted }}</p>
                        <p v-if="item.fullOldPrice > item.fullPrice" class="text-xs text-gray-400 dark:text-gray-500 line-through">
                            {{ item.fullOldPriceFormatted }}
                        </p>
                    </div>
                </div>
            </div>
        </li>
    </ul>
</template>