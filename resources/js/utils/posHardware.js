/**
 * STOKARA POS Hardware Utility
 * Supports:
 * - USB / Bluetooth HID Barcode Scanner (global rapid-keystroke listener)
 * - Web Audio API POS Scanner Beep
 * - ESC/POS Thermal Receipt Generator (58mm / 32 chars & 80mm / 48 chars)
 * - Direct Web Bluetooth Thermal Printer (BLE GATT ESC/POS)
 * - Direct WebUSB Thermal Printer (USB Printer Class 7 ESC/POS)
 */

const BLE_PRINTER_SERVICES = [
    '000018f0-0000-1000-8000-00805f9b34fb',
    'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
    '49535343-fe7d-4ae5-8fa9-9fafd205e455',
    '0000ff00-0000-1000-8000-00805f9b34fb',
    '0000ae30-0000-1000-8000-00805f9b34fb',
    '0000ffe0-0000-1000-8000-00805f9b34fb',
];

let btDevice = null;
let btCharacteristic = null;
let usbDevice = null;
let usbEndpointOut = null;
let audioCtx = null;

export function getHardwareCapabilities() {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return {
            secureContext: false,
            bluetooth: false,
            usb: false,
            hidScanner: true,
        };
    }

    return {
        secureContext: Boolean(window.isSecureContext),
        bluetooth: Boolean(navigator.bluetooth),
        usb: Boolean(navigator.usb),
        hidScanner: true,
    };
}

export function getConnectedBluetoothName() {
    if (btDevice?.gatt?.connected && btCharacteristic) {
        return btDevice.name || 'Printer Bluetooth';
    }

    return null;
}

export function getConnectedUsbName() {
    if (usbDevice?.opened && usbEndpointOut !== null) {
        return usbDevice.productName || usbDevice.manufacturerName || 'Printer USB';
    }

    return null;
}

export function playScanBeep(type = 'ok') {
    if (typeof window === 'undefined') {
        return;
    }

    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
    if (!AudioContextClass) {
        return;
    }

    try {
        if (!audioCtx) {
            audioCtx = new AudioContextClass();
        }
        if (audioCtx.state === 'suspended') {
            audioCtx.resume();
        }

        const now = audioCtx.currentTime;
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();

        osc.connect(gain);
        gain.connect(audioCtx.destination);

        if (type === 'error') {
            osc.type = 'sawtooth';
            osc.frequency.setValueAtTime(280, now);
            gain.gain.setValueAtTime(0.08, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.18);
            osc.start(now);
            osc.stop(now + 0.18);
        } else {
            osc.type = 'sine';
            osc.frequency.setValueAtTime(1850, now);
            gain.gain.setValueAtTime(0.08, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.085);
            osc.start(now);
            osc.stop(now + 0.085);
        }
    } catch {
        // Ignore audio context block before user gesture
    }
}

/**
 * Listen for fast USB/Bluetooth HID barcode scanner input anywhere on the page.
 * Ignores normal typing inside form inputs, textareas, and selects.
 */
export function createBarcodeListener(onScan, { maxIntervalMs = 65, minLength = 3 } = {}) {
    let buffer = '';
    let lastTime = 0;

    const handler = (event) => {
        const tag = event.target?.tagName?.toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || event.target?.isContentEditable) {
            return;
        }

        if (event.ctrlKey || event.altKey || event.metaKey) {
            return;
        }

        const now = Date.now();
        if (lastTime && now - lastTime > maxIntervalMs) {
            buffer = '';
        }
        lastTime = now;

        if (event.key === 'Enter') {
            const code = buffer.trim();
            buffer = '';
            lastTime = 0;

            if (code.length >= minLength) {
                event.preventDefault();
                onScan(code);
            }
            return;
        }

        if (event.key.length === 1) {
            buffer += event.key;
        }
    };

    window.addEventListener('keydown', handler);

    return () => {
        window.removeEventListener('keydown', handler);
    };
}

function paperChars(paperWidth = '58mm') {
    return paperWidth === '80mm' ? 48 : 32;
}

function sanitizeAscii(text) {
    return String(text ?? '')
        .normalize('NFKD')
        .replace(/[^\x20-\x7E]/g, '');
}

function padPair(left, right, width) {
    const l = sanitizeAscii(left);
    const r = sanitizeAscii(right);
    const space = width - l.length - r.length;

    if (space >= 1) {
        return l + ' '.repeat(space) + r;
    }

    const maxLeft = Math.max(1, width - r.length - 1);
    return l.slice(0, maxLeft) + ' ' + r;
}

function centerText(text, width) {
    const clean = sanitizeAscii(text);
    if (clean.length >= width) {
        return clean.slice(0, width);
    }
    const leftPad = Math.floor((width - clean.length) / 2);
    return ' '.repeat(leftPad) + clean;
}

function formatRpPlain(amount) {
    const num = Math.round(Number(amount) || 0);
    return 'Rp' + num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

export function buildSampleReceiptData(store = {}) {
    return {
        sale: {
            invoice_number: 'INV-TEST-0001',
            sold_at: new Date().toLocaleString('id-ID', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            }),
            cashier: 'Admin Kasir',
            payment: 'Tunai',
            total_amount: 49500,
            amount_paid: 50000,
            change_amount: 500,
            details: [
                { product: 'Beras Medium 1 kg', quantity: 2, unit: 'kg', unit_price: 16500, subtotal: 33000 },
                { product: 'Minyakita 1 Liter', quantity: 1, unit: 'botol', unit_price: 16500, subtotal: 16500 },
            ],
        },
        store: {
            name: store.name || 'Toko Anda',
            address: store.address || '',
            phone: store.phone || '',
            receipt_footer: store.receipt_footer || 'Terima kasih telah berbelanja!',
        },
    };
}

export function buildPlainTextReceipt(sale, store = {}, paperWidth = '58mm') {
    const width = paperChars(paperWidth);
    const divider = '-'.repeat(width);
    const lines = [];

    lines.push(centerText((store.name || 'STOKARA').toUpperCase(), width));
    if (store.address) {
        lines.push(centerText(store.address, width));
    }
    if (store.phone) {
        lines.push(centerText(`Telp/WA: ${store.phone}`, width));
    }
    lines.push(divider);
    lines.push(padPair('No', sale.invoice_number || '-', width));
    lines.push(padPair('Waktu', sale.sold_at || '-', width));
    lines.push(padPair('Kasir', sale.cashier || '-', width));
    lines.push(padPair('Bayar', sale.payment || '-', width));
    lines.push(divider);

    for (const item of sale.details || []) {
        lines.push(sanitizeAscii(item.product || 'Barang').slice(0, width));
        const qtySpec = `${item.quantity} ${item.unit || 'pcs'} x ${formatRpPlain(item.unit_price)}`;
        lines.push(padPair(qtySpec, formatRpPlain(item.subtotal), width));
    }

    lines.push(divider);
    lines.push(padPair('TOTAL', formatRpPlain(sale.total_amount), width));
    lines.push(padPair(sale.payment || 'Bayar', formatRpPlain(sale.amount_paid), width));
    lines.push(padPair('Kembali', formatRpPlain(sale.change_amount), width));
    lines.push(divider);
    lines.push(centerText(store.receipt_footer || 'Terima kasih telah berbelanja!', width));
    lines.push(centerText('STOKARA POS', width));

    return lines.join('\n');
}

export function buildEscPosReceipt(sale, store = {}, paperWidth = '58mm') {
    const encoder = new TextEncoder();
    const width = paperChars(paperWidth);
    const divider = '-'.repeat(width) + '\n';
    const chunks = [];

    const pushBytes = (...bytes) => chunks.push(new Uint8Array(bytes));
    const pushText = (str) => chunks.push(encoder.encode(sanitizeAscii(str)));

    // ESC @ (Init)
    pushBytes(0x1b, 0x40);

    // Center header
    pushBytes(0x1b, 0x61, 0x01);
    pushBytes(0x1b, 0x45, 0x01); // Bold on
    pushBytes(0x1d, 0x21, 0x10); // Double height
    pushText(`${(store.name || 'STOKARA').toUpperCase()}\n`);
    pushBytes(0x1d, 0x21, 0x00); // Normal size
    pushBytes(0x1b, 0x45, 0x00); // Bold off

    if (store.address) {
        pushText(`${store.address}\n`);
    }
    if (store.phone) {
        pushText(`Telp/WA: ${store.phone}\n`);
    }

    // Left align body
    pushBytes(0x1b, 0x61, 0x00);
    pushText(divider);
    pushText(padPair('No', sale.invoice_number || '-', width) + '\n');
    pushText(padPair('Waktu', sale.sold_at || '-', width) + '\n');
    pushText(padPair('Kasir', sale.cashier || '-', width) + '\n');
    pushText(padPair('Bayar', sale.payment || '-', width) + '\n');
    pushText(divider);

    for (const item of sale.details || []) {
        pushText(sanitizeAscii(item.product || 'Barang').slice(0, width) + '\n');
        const qtySpec = `${item.quantity} ${item.unit || 'pcs'} x ${formatRpPlain(item.unit_price)}`;
        pushText(padPair(qtySpec, formatRpPlain(item.subtotal), width) + '\n');
    }

    pushText(divider);
    pushBytes(0x1b, 0x45, 0x01); // Bold on
    pushText(padPair('TOTAL', formatRpPlain(sale.total_amount), width) + '\n');
    pushBytes(0x1b, 0x45, 0x00); // Bold off
    pushText(padPair(sale.payment || 'Bayar', formatRpPlain(sale.amount_paid), width) + '\n');
    pushText(padPair('Kembali', formatRpPlain(sale.change_amount), width) + '\n');
    pushText(divider);

    // Center footer
    pushBytes(0x1b, 0x61, 0x01);
    pushText(`${store.receipt_footer || 'Terima kasih telah berbelanja!'}\n`);
    pushText('STOKARA POS\n\n\n\n');

    // GS V 66 0 (Feed & partial cut)
    pushBytes(0x1d, 0x56, 0x42, 0x00);

    const totalLen = chunks.reduce((sum, c) => sum + c.length, 0);
    const merged = new Uint8Array(totalLen);
    let offset = 0;
    for (const chunk of chunks) {
        merged.set(chunk, offset);
        offset += chunk.length;
    }

    return merged;
}

export async function connectBluetoothPrinter() {
    if (!navigator.bluetooth) {
        throw new Error('Browser ini belum mendukung Web Bluetooth. Gunakan Google Chrome atau Microsoft Edge pada koneksi HTTPS.');
    }

    const device = await navigator.bluetooth.requestDevice({
        acceptAllDevices: true,
        optionalServices: BLE_PRINTER_SERVICES,
    });

    const server = await device.gatt.connect();
    let writable = null;

    for (const serviceUuid of BLE_PRINTER_SERVICES) {
        try {
            const service = await server.getPrimaryService(serviceUuid);
            const chars = await service.getCharacteristics();
            writable = chars.find((c) => c.properties.write || c.properties.writeWithoutResponse);
            if (writable) {
                break;
            }
        } catch {
            // Try next printer service UUID
        }
    }

    if (!writable) {
        const services = await server.getPrimaryServices();
        for (const service of services) {
            const chars = await service.getCharacteristics();
            writable = chars.find((c) => c.properties.write || c.properties.writeWithoutResponse);
            if (writable) {
                break;
            }
        }
    }

    if (!writable) {
        device.gatt.disconnect();
        throw new Error('Perangkat Bluetooth terhubung, tetapi tidak ditemukan layanan cetak ESC/POS yang kompatibel.');
    }

    btDevice = device;
    btCharacteristic = writable;

    return device.name || 'Printer Bluetooth';
}

export function disconnectBluetoothPrinter() {
    if (btDevice?.gatt?.connected) {
        btDevice.gatt.disconnect();
    }
    btDevice = null;
    btCharacteristic = null;
}

export async function printViaBluetooth(escPosBytes) {
    if (!btDevice?.gatt?.connected || !btCharacteristic) {
        await connectBluetoothPrinter();
    }

    const chunkSize = 100;
    for (let i = 0; i < escPosBytes.length; i += chunkSize) {
        const slice = escPosBytes.slice(i, i + chunkSize);
        if (btCharacteristic.properties.writeWithoutResponse) {
            await btCharacteristic.writeValueWithoutResponse(slice);
        } else {
            await btCharacteristic.writeValue(slice);
        }
        await new Promise((resolve) => setTimeout(resolve, 25));
    }
}

export async function connectUsbPrinter() {
    if (!navigator.usb) {
        throw new Error('Browser ini belum mendukung WebUSB. Gunakan Google Chrome atau Microsoft Edge pada koneksi HTTPS.');
    }

    const device = await navigator.usb.requestDevice({
        filters: [{ classCode: 7 }],
    });

    await device.open();
    if (device.configuration === null) {
        await device.selectConfiguration(1);
    }

    let claimedInterface = null;
    let endpointOut = null;

    for (const iface of device.configuration.interfaces) {
        const alt = iface.alternates.find((a) => a.interfaceClass === 7) || iface.alternates[0];
        const outEp = alt?.endpoints?.find((ep) => ep.direction === 'out');
        if (outEp) {
            claimedInterface = iface.interfaceNumber;
            endpointOut = outEp.endpointNumber;
            break;
        }
    }

    if (claimedInterface === null || endpointOut === null) {
        await device.close();
        throw new Error('Endpoint cetak USB tidak ditemukan pada perangkat ini.');
    }

    await device.claimInterface(claimedInterface);
    usbDevice = device;
    usbEndpointOut = endpointOut;

    return device.productName || device.manufacturerName || 'Printer USB';
}

export async function disconnectUsbPrinter() {
    if (usbDevice?.opened) {
        try {
            await usbDevice.close();
        } catch {
            // Ignore close errors
        }
    }
    usbDevice = null;
    usbEndpointOut = null;
}

export async function printViaUsb(escPosBytes) {
    if (!usbDevice?.opened || usbEndpointOut === null) {
        await connectUsbPrinter();
    }

    await usbDevice.transferOut(usbEndpointOut, escPosBytes);
}
