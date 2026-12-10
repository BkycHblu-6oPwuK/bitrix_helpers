<script setup lang="ts">
import type { DeliveryDTO } from '~/types/pages/checkout'

const ctx = useCheckoutPage()
const info = computed(() => ctx.delivery.delivery)
const selected = computed(() => ctx.delivery.selectedDelivery)
const options = computed(() => Object.values(info.value?.deliveries ?? {}).sort((a, b) => a.sort - b.sort))
const hasAddressProperty = computed(() => ctx.checkout?.properties.some(p => p.isAddress) ?? false)

const priceLabel = (d: DeliveryDTO) => (d.price > 0 ? d.priceFormatted : 'Бесплатно')

function onExtraService(id: string, value: string | number) {
    ctx.delivery.setExtraServiceValue(id, value)
    ctx.refresh()
}
</script>

<template>
    <CheckoutMessages :blocks="['REGION', 'DELIVERY']" />

    <CheckoutLocation />

    <p v-if="info?.message" class="rounded-lg bg-gray-100 dark:bg-gray-800 px-4 py-3 text-sm text-gray-700 dark:text-gray-300">{{ info.message }}</p>

    <div v-if="options.length" role="radiogroup" aria-label="Способ доставки" class="space-y-3">
        <CheckoutOption
            v-for="d in options"
            :key="d.id"
            name="delivery"
            :value="d.id"
            :checked="d.id === info?.selectedId"
            :title="d.name"
            :description="d.deliveryPeriod || d.description"
            :aside="priceLabel(d)"
            :logo="d.logotip"
            @select="ctx.delivery.setDeliveryId(d.id)"
        />
    </div>
    <p v-else class="text-sm text-gray-500 dark:text-gray-400">
        {{
            ctx.location.text
                ? 'Для этого адреса нет доступных способов доставки.'
                : 'Укажите город — после этого появятся способы доставки.'
        }}
    </p>

    <template v-if="selected">
        <template v-if="ctx.delivery.isCourierDelivery">
            <CheckoutProperties v-if="hasAddressProperty" address />
            <CheckoutField
                v-else
                label="Адрес доставки"
                autocomplete="street-address"
                :model-value="ctx.location.address"
                @update:model-value="ctx.location.setAddress(String($event))"
            />
        </template>

        <div v-else-if="ctx.delivery.isStoreDelivery" role="radiogroup" aria-label="Магазин" class="space-y-3">
            <CheckoutOption
                v-for="store in selected.storeList"
                :key="store.id"
                name="store"
                :value="store.id"
                :checked="store.id === info?.storeSelectedId"
                :title="store.title"
                :description="[store.address, store.schedule, store.phone].filter(Boolean).join(' · ')"
                @select="ctx.delivery.setStore(store.id)"
            />
        </div>

        <div v-else-if="ctx.delivery.isPickupDelivery">
            <div v-if="selected?.pvzPoints?.length" role="radiogroup" aria-label="Пункт выдачи" class="space-y-3">
                <CheckoutOption
                    v-for="pvz in selected.pvzPoints"
                    :key="pvz.id"
                    name="pvz"
                    :value="pvz.id"
                    :checked="pvz.id === ctx.location.selectedPvz"
                    :title="pvz.name"
                    :description="[pvz.address, pvz.schedule, pvz.phone].filter(Boolean).join(' · ')"
                    @select="ctx.location.selectPvz(pvz)"
                />
            </div>
            <slot v-else name="pickup" :address="ctx.location.displayAddress">
                <p class="text-sm text-gray-700 dark:text-gray-300">
                    <template v-if="ctx.location.selectedPvz">Пункт выдачи: {{ ctx.location.displayAddress }}</template>
                    <template v-else>Пункт выдачи не выбран</template>
                </p>
            </slot>
        </div>

        <CheckoutField
            v-for="service in ctx.delivery.extraServices.filter(s => s.values.length)"
            :key="service.id"
            :label="service.title"
            :model-value="service.value ?? ''"
            :options="service.values.map(v => ({ value: v.id, label: v.price > 0 ? `${v.title} (+${v.priceFormatted})` : v.title }))"
            @update:model-value="onExtraService(service.id, $event)"
        />
    </template>
</template>