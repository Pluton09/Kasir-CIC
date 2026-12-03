<script setup>
import { computed } from 'vue';
import { colorFromName, initials, rupiah } from '../../lib/format.js';

const props = defineProps({
    menu: {
        type: Object,
        required: true,
    },
});

defineEmits(['add']);

const hasPrice = computed(() => props.menu.price !== null && props.menu.price !== undefined);
const isTracked = computed(() => props.menu.track_stock === true);
const stock = computed(() => Number(props.menu.stock ?? 0));
const isOutOfStock = computed(() => isTracked.value && stock.value <= 0);
const isDisabled = computed(() => !hasPrice.value || isOutOfStock.value);

const label = computed(() => {
    if (!hasPrice.value) {
        return `${props.menu.name} belum ada harga`;
    }

    if (isOutOfStock.value) {
        return `${props.menu.name} habis`;
    }

    return `Tambah ${props.menu.name} ke pesanan`;
});
</script>

<template>
    <button
        type="button"
        class="menu-card"
        :class="{ unpriced: !hasPrice, 'out-of-stock': isOutOfStock }"
        :style="{ '--menu-accent': colorFromName(menu.name) }"
        :aria-label="label"
        :disabled="isDisabled"
        @click="$emit('add', menu)"
    >
        <span class="menu-top">
            <span class="menu-avatar" aria-hidden="true">{{ initials(menu.name) }}</span>
            <span class="menu-name">{{ menu.name }}</span>
        </span>

        <span class="menu-bottom">
            <span class="menu-price">
                {{ hasPrice ? rupiah(menu.price) : 'Harga belum diisi' }}
            </span>
            <span
                v-if="isTracked && hasPrice"
                class="menu-stock"
                :class="{ empty: isOutOfStock }"
            >
                {{ isOutOfStock ? 'Habis' : `Stok ${stock}` }}
            </span>
        </span>

        <span v-if="hasPrice && !isOutOfStock" class="menu-add-badge" aria-hidden="true">+</span>
    </button>
</template>
