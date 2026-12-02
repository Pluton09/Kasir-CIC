/**
 * Pembangun perintah ESC/POS untuk printer thermal Bluetooth.
 *
 * Semua fungsi di sini murni: tidak menyentuh DOM, jaringan, atau localStorage.
 * Hasil akhirnya berupa Uint8Array yang siap dikirim ke characteristic printer.
 *
 * Lebar kertas:
 * - 58 mm = 32 karakter per baris
 * - 80 mm = 48 karakter per baris
 */

import { rupiah } from './format.js';

export const PAPER_WIDTHS = Object.freeze({
    58: 32,
    80: 48,
});

const ESC = 0x1b;
const GS = 0x1d;
const LF = 0x0a;

/**
 * Ubah teks menjadi ASCII 7-bit. Huruf beraksen diuraikan lebih dulu
 * (é -> e), lalu karakter yang tidak dikenal diganti tanda tanya supaya
 * printer tidak menerima byte acak.
 */
export function asciiText(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[\u2018\u2019]/g, "'")
        .replace(/[\u201c\u201d]/g, '"')
        .replace(/[\u2013\u2014]/g, '-')
        .replace(/\u00a0/g, ' ')
        .replace(/[^\x20-\x7e\n]/g, '?');
}

function paperWidth(value) {
    return Number(value) === 80 ? PAPER_WIDTHS[80] : PAPER_WIDTHS[58];
}

function wrapText(text, width) {
    const source = asciiText(text);
    const lines = [];

    for (const part of source.split('\n')) {
        if (part.length === 0) {
            lines.push('');
            continue;
        }

        let rest = part;

        while (rest.length > width) {
            lines.push(rest.slice(0, width));
            rest = rest.slice(width);
        }

        lines.push(rest);
    }

    return lines.length > 0 ? lines : [''];
}

/**
 * Susun satu baris dua kolom (kiri-kanan) dengan lebar karakter tertentu.
 * Nama menu yang panjang akan dibungkus, nominal tetap di kanan.
 *
 * @returns {string[]}
 */
export function fitColumns(left, right, width) {
    const rightText = asciiText(right).trim();
    const leftText = asciiText(left);

    if (rightText.length + 1 >= width) {
        return [
            ...wrapText(leftText, width),
            ...wrapText(rightText, width).map((line) => line.padStart(width)),
        ];
    }

    const available = width - rightText.length - 1;
    const lines = [];
    let rest = leftText;

    while (rest.length > available) {
        lines.push(rest.slice(0, available));
        rest = rest.slice(available);
    }

    const padding = Math.max(1, width - rest.length - rightText.length);

    lines.push(rest + ' '.repeat(padding) + rightText);

    return lines;
}

export class EscPosBuilder {
    constructor(options = {}) {
        this.width = paperWidth(options.paperWidth ?? 58);
        this.bytes = [];
    }

    raw(values) {
        for (const value of values) {
            this.bytes.push(value & 0xff);
        }

        return this;
    }

    /** Inisialisasi printer. */
    init() {
        return this.raw([ESC, 0x40]);
    }

    /** Rata kiri (left), tengah (center), atau kanan (right). */
    align(direction = 'left') {
        const value = { left: 0, center: 1, right: 2 }[direction] ?? 0;

        return this.raw([ESC, 0x61, value]);
    }

    bold(on = true) {
        return this.raw([ESC, 0x45, on ? 1 : 0]);
    }

    text(value) {
        const text = asciiText(value);

        for (const character of text) {
            this.bytes.push(character === '\n' ? LF : character.charCodeAt(0));
        }

        return this;
    }

    line(value = '') {
        this.text(value);

        return this.raw([LF]);
    }

    divider(character = '-') {
        const symbol = asciiText(character).charAt(0) || '-';

        return this.line(symbol.repeat(this.width));
    }

    columns(left, right) {
        for (const line of fitColumns(left, right, this.width)) {
            this.line(line);
        }

        return this;
    }

    feed(count = 1) {
        const lines = Math.max(0, Math.min(255, Number(count) || 0));

        return this.raw([ESC, 0x64, lines]);
    }

    cut() {
        return this.raw([GS, 0x56, 0x42, 0x00]);
    }

    toBytes() {
        return new Uint8Array(this.bytes);
    }
}

/**
 * Susun struk transaksi. Data berasal dari respons server; fungsi ini hanya
 * memformat, tidak menghitung ulang total.
 *
 * @param {object} receipt
 * @param {object} options
 * @returns {Uint8Array}
 */
export function buildReceiptBytes(receipt, options = {}) {
    const builder = new EscPosBuilder({ paperWidth: options.paperWidth });
    const shopName = asciiText(options.shopName || 'Kasir Kantin').trim() || 'Kasir Kantin';
    const footer = asciiText(options.footer ?? '').trim();
    const money = (value) => rupiah(value);

    builder.init().align('center').bold().line(shopName).bold(false).align('left');
    builder.divider();

    builder.columns(receipt.code || '-', `${receipt.time || ''} WIB`.trim());

    if (receipt.cashier) {
        builder.line(`Kasir: ${receipt.cashier}`);
    }

    if (receipt.tableNo) {
        builder.line(`Meja: ${receipt.tableNo}`);
    }

    if (receipt.customerName) {
        builder.line(`Pelanggan: ${receipt.customerName}`);
    }

    if (receipt.note) {
        builder.line(`Catatan: ${receipt.note}`);
    }

    for (const group of receipt.groups ?? []) {
        builder.divider();
        builder.bold().line(group.tenantName || 'Tanpa tenant').bold(false);

        for (const line of group.lines ?? []) {
            builder.columns(`${line.qty} x ${line.menuName}`, money(line.subtotal));
        }

        if ((group.lines ?? []).length > 1) {
            builder.columns('Subtotal', money(group.subtotal));
        }
    }

    builder.divider();
    builder.bold().columns('Total', money(receipt.total)).bold(false);
    builder.columns(receipt.paymentMethod || 'Pembayaran', money(receipt.paidAmount));
    builder.columns('Kembalian', money(receipt.changeAmount));

    if (footer) {
        builder.feed(1).align('center').line(footer);
    }

    builder.feed(3).cut();

    return builder.toBytes();
}

/**
 * Susun struk percobaan untuk memastikan printer dan pengaturan bekerja.
 *
 * @returns {Uint8Array}
 */
export function buildTestBytes(options = {}) {
    const builder = new EscPosBuilder({ paperWidth: options.paperWidth });
    const shopName = asciiText(options.shopName || 'Kasir Kantin').trim() || 'Kasir Kantin';
    const footer = asciiText(options.footer ?? '').trim();
    const width = paperWidth(options.paperWidth);

    builder.init().align('center').bold().line(shopName).bold(false);
    builder.line('Cetak tes printer');
    builder.align('left').divider();
    builder.line(`Lebar kertas: ${width === PAPER_WIDTHS[80] ? '80 mm (48 karakter)' : '58 mm (32 karakter)'}`);
    builder.columns('Contoh item', rupiah(6000));
    builder.columns('Contoh item kedua', rupiah(12000));
    builder.divider();
    builder.bold().columns('Total', rupiah(18000)).bold(false);
    builder.divider();
    builder.line('Jika teks ini terbaca, printer siap dipakai.');

    if (footer) {
        builder.feed(1).align('center').line(footer);
    }

    builder.feed(3).cut();

    return builder.toBytes();
}
