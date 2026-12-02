<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { buildReceiptBytes, buildTestBytes } from '../../lib/escpos.js';
import { rupiah } from '../../lib/format.js';
import {
    connectPrinter,
    getConnectedPrinterName,
    isBluetoothSupported,
    isPrinterConnected,
    loadPrinterSettings,
    printBytes,
    savePrinterSettings,
} from '../../lib/printer.js';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    receipt: {
        type: Object,
        default: null,
    },
    groups: {
        type: Array,
        default: () => [],
    },
    time: {
        type: String,
        default: '',
    },
    cashierName: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close']);

const unsupportedMessage = 'Cetak Bluetooth hanya didukung Chrome atau Edge di Android dan halaman HTTPS. Gunakan "Cetak lewat browser" sebagai cadangan.';

const supported = isBluetoothSupported();
const settings = ref(loadPrinterSettings());
const printerName = ref(getConnectedPrinterName());
const busy = ref(false);
const error = ref('');
const notice = ref('');
const lastAction = ref(null);

const receiptPayload = computed(() => {
    const data = props.receipt ?? {};

    return {
        code: data.code,
        time: props.time,
        cashier: props.cashierName,
        tableNo: data.table_no,
        customerName: data.customer_name,
        note: data.note,
        groups: props.groups.map((group) => ({
            tenantName: group.tenantName,
            subtotal: group.subtotal,
            lines: group.lines.map((line) => ({
                qty: line.qty,
                menuName: line.menu_name,
                subtotal: line.subtotal,
            })),
        })),
        total: data.total,
        paymentMethod: data.payment_method,
        paidAmount: data.paid_amount,
        changeAmount: data.change_amount,
    };
});

function describeError(reason) {
    const message = String(reason?.message || '');

    if (message === '') {
        return 'Gagal mencetak. Pastikan printer menyala dan terhubung, lalu coba lagi.';
    }

    if (/belum terhubung/i.test(message)) {
        return message;
    }

    if (/tidak tersedia/i.test(message)) {
        return unsupportedMessage;
    }

    if (/No device selected|User cancelled|dibatalkan/i.test(message)) {
        return 'Pemilihan printer dibatalkan.';
    }

    if (/GATT|NetworkError|disconnected|terputus/i.test(message)) {
        return 'Koneksi ke printer terputus. Hubungkan ulang lalu coba lagi.';
    }

    if (/karakteristik|layanan/i.test(message)) {
        return message;
    }

    return 'Gagal mencetak. Pastikan printer menyala dan terhubung, lalu coba lagi.';
}

async function connect() {
    error.value = '';
    notice.value = '';

    if (!supported) {
        error.value = unsupportedMessage;

        return;
    }

    lastAction.value = connect;
    busy.value = true;

    try {
        const name = await connectPrinter();

        printerName.value = name;
        notice.value = `Terhubung ke ${name}.`;
    } catch (reason) {
        printerName.value = getConnectedPrinterName();
        error.value = describeError(reason);
    } finally {
        busy.value = false;
    }
}

async function printWith(kind) {
    error.value = '';
    notice.value = '';
    lastAction.value = () => printWith(kind);
    busy.value = true;

    try {
        if (!supported) {
            throw new Error('Web Bluetooth tidak tersedia.');
        }

        if (!isPrinterConnected()) {
            throw new Error('Printer belum terhubung. Klik "Hubungkan printer" dulu.');
        }

        const bytes = kind === 'test'
            ? buildTestBytes(settings.value)
            : buildReceiptBytes(receiptPayload.value, settings.value);

        await printBytes(bytes);
        notice.value = 'Data struk sudah dikirim ke printer.';
    } catch (reason) {
        error.value = describeError(reason);
    } finally {
        busy.value = false;
    }
}

function printReceipt() {
    return printWith('receipt');
}

function printTest() {
    return printWith('test');
}

function retry() {
    if (typeof lastAction.value === 'function') {
        lastAction.value();
    }
}

function printViaBrowser() {
    window.print();
}

function close() {
    emit('close');
}

function onKeydown(event) {
    if (event.key === 'Escape' && props.open) {
        close();
    }
}

watch(
    settings,
    (value) => {
        savePrinterSettings(value);
    },
    { deep: true },
);

watch(
    () => props.open,
    (open) => {
        document.body.style.overflow = open ? 'hidden' : '';

        if (open) {
            error.value = '';
            notice.value = '';
            lastAction.value = null;
            settings.value = loadPrinterSettings();
            printerName.value = getConnectedPrinterName();
        }
    },
);

onMounted(() => window.addEventListener('keydown', onKeydown));

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    document.body.style.overflow = '';
});
</script>

<template>
    <Teleport to="body">
        <div v-if="open && receipt" class="modal-overlay" @click.self="close">
            <div class="modal-card receipt-dialog" role="dialog" aria-modal="true" aria-labelledby="receipt-title">
                <div class="receipt-success-badge">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="20 6 9 17 4 12"/>
                    </svg>
                    <span>Pembayaran Lunas</span>
                </div>

                <div class="modal-head">
                    <h3 id="receipt-title">Transaksi berhasil</h3>
                    <button type="button" class="modal-close" aria-label="Tutup" @click="close">
                        ×
                    </button>
                </div>

                <div class="receipt receipt-print-area">
                    <div class="receipt-shop">{{ settings.shopName }}</div>

                    <div class="receipt-row">
                        <strong>{{ receipt.code }}</strong>
                        <span>{{ time }} WIB</span>
                    </div>

                    <div class="receipt-meta">
                        <span v-if="cashierName">Kasir: {{ cashierName }}</span>
                        <span v-if="receipt.table_no">Meja {{ receipt.table_no }}</span>
                        <span v-if="receipt.customer_name">{{ receipt.customer_name }}</span>
                        <span v-if="receipt.note">Catatan: {{ receipt.note }}</span>
                    </div>

                    <div
                        v-for="group in groups"
                        :key="group.tenantId"
                        class="receipt-group"
                    >
                        <h4>{{ group.tenantName }}</h4>
                        <div
                            v-for="(item, index) in group.lines"
                            :key="index"
                            class="receipt-row"
                        >
                            <span>{{ item.qty }} × {{ item.menu_name }}</span>
                            <span>{{ rupiah(item.subtotal) }}</span>
                        </div>
                    </div>

                    <div class="receipt-total">
                        <strong>Total</strong>
                        <strong>{{ rupiah(receipt.total) }}</strong>
                    </div>

                    <div class="receipt-row">
                        <span>{{ receipt.payment_method }}</span>
                        <span>{{ rupiah(receipt.paid_amount) }}</span>
                    </div>
                    <div class="receipt-row">
                        <span>Kembalian</span>
                        <span>{{ rupiah(receipt.change_amount) }}</span>
                    </div>
                </div>

                <section class="print-panel">
                    <div class="print-head">
                        <strong>Printer Bluetooth</strong>
                        <span class="badge" :class="printerName ? 'on' : 'off'">
                            {{ printerName || 'Belum terhubung' }}
                        </span>
                    </div>

                    <p v-if="!supported" class="print-hint">{{ unsupportedMessage }}</p>

                    <div v-else class="print-actions">
                        <button type="button" :disabled="busy" @click="connect">
                            {{ printerName ? 'Hubungkan ulang' : 'Hubungkan printer' }}
                        </button>
                        <button type="button" class="pri" :disabled="busy || !printerName" @click="printReceipt">
                            {{ busy ? 'Memproses...' : 'Cetak struk' }}
                        </button>
                        <button type="button" :disabled="busy || !printerName" @click="printTest">
                            Cetak tes
                        </button>
                    </div>

                    <p v-if="notice" class="print-notice">{{ notice }}</p>

                    <p v-if="error" class="error print-error" role="alert">
                        <span>{{ error }}</span>
                        <button type="button" class="link-btn" :disabled="busy" @click="retry">
                            Coba lagi
                        </button>
                    </p>

                    <details class="print-settings">
                        <summary>Pengaturan printer</summary>

                        <label>
                            Lebar kertas
                            <select v-model.number="settings.paperWidth">
                                <option :value="58">58 mm (32 karakter)</option>
                                <option :value="80">80 mm (48 karakter)</option>
                            </select>
                        </label>

                        <label>
                            Nama usaha (header)
                            <input v-model="settings.shopName" type="text" maxlength="40">
                        </label>

                        <label>
                            Teks footer
                            <input v-model="settings.footer" type="text" maxlength="80">
                        </label>

                        <p class="print-hint">Pengaturan disimpan di perangkat ini.</p>
                    </details>
                </section>

                <div class="modal-actions">
                    <button type="button" @click="printViaBrowser">
                        Cetak lewat browser
                    </button>
                    <button type="button" class="btn-primary" @click="close">
                        Pesanan baru
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
