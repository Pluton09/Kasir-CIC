/**
 * Service koneksi printer thermal lewat Web Bluetooth.
 *
 * Web Bluetooth hanya tersedia di browser yang mendukung (Chrome/Edge di
 * Android atau desktop) dan halaman harus dibuka lewat HTTPS (localhost
 * dikecualikan). Koneksi selalu dipicu oleh klik pengguna.
 */

export const PRINTER_SERVICE_UUIDS = Object.freeze([
    '000018f0-0000-1000-8000-00805f9b34fb',
    '0000ff00-0000-1000-8000-00805f9b34fb',
    '0000ffe0-0000-1000-8000-00805f9b34fb',
    '49535343-fe7d-4ae5-8fa9-9fafd205e455',
    'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
]);

export const DEFAULT_PRINTER_SETTINGS = Object.freeze({
    paperWidth: 58,
    shopName: 'Kasir Kantin',
    footer: 'Terima kasih sudah berbelanja',
});

const SETTINGS_KEY = 'kasir.printer.settings';
const DEFAULT_CHUNK_SIZE = 100;
const DEFAULT_CHUNK_DELAY = 30;

let device = null;
let characteristic = null;

export function isBluetoothSupported() {
    return (
        typeof navigator !== 'undefined'
        && typeof navigator.bluetooth === 'object'
        && typeof navigator.bluetooth?.requestDevice === 'function'
    );
}

export function isPrinterConnected() {
    return Boolean(device?.gatt?.connected && characteristic);
}

export function getConnectedPrinterName() {
    return device?.name || '';
}

export function loadPrinterSettings() {
    try {
        const raw = localStorage.getItem(SETTINGS_KEY);

        if (!raw) {
            return { ...DEFAULT_PRINTER_SETTINGS };
        }

        const saved = JSON.parse(raw);

        return {
            paperWidth: Number(saved?.paperWidth) === 80 ? 80 : 58,
            shopName: normalizeText(saved?.shopName, DEFAULT_PRINTER_SETTINGS.shopName, 40),
            footer: normalizeText(saved?.footer, DEFAULT_PRINTER_SETTINGS.footer, 80),
        };
    } catch {
        return { ...DEFAULT_PRINTER_SETTINGS };
    }
}

export function savePrinterSettings(settings) {
    const value = {
        paperWidth: Number(settings?.paperWidth) === 80 ? 80 : 58,
        shopName: normalizeText(settings?.shopName, DEFAULT_PRINTER_SETTINGS.shopName, 40),
        footer: normalizeText(settings?.footer, DEFAULT_PRINTER_SETTINGS.footer, 80),
    };

    try {
        localStorage.setItem(SETTINGS_KEY, JSON.stringify(value));

        return true;
    } catch {
        return false;
    }
}

/**
 * Minta pengguna memilih printer, lalu cari characteristic yang bisa ditulis.
 * Mengembalikan nama printer yang terhubung.
 */
export async function connectPrinter() {
    if (!isBluetoothSupported()) {
        throw new Error('Web Bluetooth tidak tersedia di browser ini.');
    }

    if (isPrinterConnected()) {
        return getConnectedPrinterName() || 'Printer Bluetooth';
    }

    let selected = device;

    if (!selected) {
        selected = await navigator.bluetooth.requestDevice({
            acceptAllDevices: true,
            optionalServices: [...PRINTER_SERVICE_UUIDS],
        });

        selected.addEventListener('gattserverdisconnected', () => {
            characteristic = null;
        });
    }

    const server = selected.gatt.connected ? selected.gatt : await selected.gatt.connect();
    const writable = await findWritableCharacteristic(server);

    device = selected;
    characteristic = writable;

    return getConnectedPrinterName() || 'Printer Bluetooth';
}

export function disconnectPrinter() {
    try {
        if (device?.gatt?.connected) {
            device.gatt.disconnect();
        }
    } catch {
        // Printer mungkin sudah terputus; tidak perlu dilempar ke UI.
    }

    characteristic = null;
}

async function findWritableCharacteristic(server) {
    let services = [];

    try {
        services = await server.getPrimaryServices();
    } catch {
        throw new Error('Tidak bisa membaca layanan printer.');
    }

    for (const service of services) {
        let characteristics = [];

        try {
            characteristics = await service.getCharacteristics();
        } catch {
            continue;
        }

        for (const item of characteristics) {
            if (item.properties?.write || item.properties?.writeWithoutResponse) {
                return item;
            }
        }
    }

    throw new Error('Printer tidak punya karakteristik tulis. Pastikan perangkat mendukung BLE.');
}

/**
 * Kirim byte per potongan kecil. Default 100 byte; ubah lewat options.chunkSize
 * (mis. 20) bila printer lambat atau macet.
 */
export async function printBytes(bytes, options = {}) {
    if (!isPrinterConnected()) {
        throw new Error('Printer belum terhubung. Klik "Hubungkan printer" dulu.');
    }

    const data = bytes instanceof Uint8Array ? bytes : Uint8Array.from(bytes ?? []);
    const chunkSize = Math.max(1, Number(options.chunkSize) || DEFAULT_CHUNK_SIZE);
    const delayMs = Number.isFinite(options.delayMs) ? Math.max(0, options.delayMs) : DEFAULT_CHUNK_DELAY;

    for (let offset = 0; offset < data.length; offset += chunkSize) {
        const chunk = data.subarray(offset, offset + chunkSize);

        await writeChunk(characteristic, chunk);

        if (offset + chunkSize < data.length && delayMs > 0) {
            await wait(delayMs);
        }
    }
}

async function writeChunk(target, chunk) {
    if (target.properties?.writeWithoutResponse && typeof target.writeValueWithoutResponse === 'function') {
        await target.writeValueWithoutResponse(chunk);

        return;
    }

    if (typeof target.writeValueWithResponse === 'function') {
        await target.writeValueWithResponse(chunk);

        return;
    }

    await target.writeValue(chunk);
}

function wait(ms) {
    return new Promise((resolve) => {
        setTimeout(resolve, ms);
    });
}

function normalizeText(value, fallback, maxLength) {
    const text = typeof value === 'string' ? value.trim() : '';

    if (text === '') {
        return fallback;
    }

    return text.slice(0, maxLength);
}
