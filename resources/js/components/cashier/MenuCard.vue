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
        :aria-label="label"
        :disabled="isDisabled"
        @click="$emit('add', menu)"
    >
        <span
            class="menu-thumb"
            :style="{ backgroundColor: colorFromName(menu.name) }"
        >
            <span class="menu-thumb-label">{{ initials(menu.name) }}</span>
            <span v-if="hasPrice && !isOutOfStock" class="menu-add-badge" aria-hidden="true">+</span>
        </span>

        <span class="menu-body">
            <span class="menu-name">{{ menu.name }}</span>
            <span class="menu-price">
                {{ hasPrice ? rupiah(menu.price) : 'Harga belum diisi' }}
            </span>
            <span
                v-if="isTracked"
                class="menu-stock"
                :class="{ empty: isOutOfStock }"
            >
                {{ isOutOfStock ? 'Habis' : `Stok ${stock}` }}
            </span>
        </span>
    </button>
</template>
