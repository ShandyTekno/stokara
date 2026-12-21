/**
 * Generator QRIS Dinamis (EMVCo MPM / QRIS Indonesia) & QR Code ISO/IEC 18004 (pure JS, offline).
 */

/**
 * Hitung CRC-16/CCITT-FALSE (polinomial 0x1021, initial 0xFFFF) sesuai spesifikasi EMVCo Tag 63.
 *
 * @param {string} input
 * @returns {string}
 */
export function crc16Ccitt(input) {
    let crc = 0xffff;
    for (let i = 0; i < input.length; i++) {
        crc ^= input.charCodeAt(i) << 8;
        for (let b = 0; b < 8; b++) {
            crc = crc & 0x8000 ? ((crc << 1) ^ 0x1021) & 0xffff : (crc << 1) & 0xffff;
        }
    }
    return crc.toString(16).toUpperCase().padStart(4, '0');
}

function tlv(tag, value) {
    const str = String(value);
    return `${tag}${String(str.length).padStart(2, '0')}${str}`;
}

function parseTopLevelTlv(payload) {
    const items = [];
    let i = 0;
    while (i + 4 <= payload.length) {
        const tag = payload.slice(i, i + 2);
        const len = Number.parseInt(payload.slice(i + 2, i + 4), 10);
        if (Number.isNaN(len) || len < 0 || i + 4 + len > payload.length) {
            return null;
        }
        items.push({ tag, value: payload.slice(i + 4, i + 4 + len) });
        i += 4 + len;
    }
    return i === payload.length ? items : null;
}

function sanitizeAscii(text, fallback, maxLen) {
    const clean = String(text || '')
        .normalize('NFKD')
        .replace(/[^\x20-\x7E]/g, '')
        .trim()
        .toUpperCase()
        .slice(0, maxLen);
    return clean || fallback;
}

/**
 * Validasi apakah teks QRIS statis merupakan payload EMVCo/QRIS Merchant yang valid (diawali 000201).
 *
 * @param {string} raw
 * @returns {{ valid: boolean, reason: string }}
 */
export function validateStaticQris(raw) {
    const cleaned = String(raw || '').replace(/[\r\n]+/g, '').trim();
    if (!cleaned) {
        return { valid: false, reason: 'empty' };
    }
    if (/^https?:\/\//i.test(cleaned)) {
        return { valid: false, reason: 'url' };
    }
    if (!cleaned.startsWith('000201')) {
        return { valid: false, reason: 'prefix' };
    }
    const parsed = parseTopLevelTlv(cleaned);
    if (!parsed || parsed.length < 4) {
        return { valid: false, reason: 'tlv' };
    }
    const isDynamicSource = parsed.some((item) => item.tag === '01' && item.value === '12');
    return { valid: true, reason: isDynamicSource ? 'dynamic_source' : 'ok' };
}

/**
 * Bangun payload QRIS Dinamis dengan nominal otomatis (Tag 54).
 * Jika staticQris merchant diisi dan valid, akan dikonversi dari statis (010211) ke dinamis (010212)
 * dengan nominal transaksi dan CRC16 baru.
 *
 * @param {{ amount: number, merchantName?: string, merchantCity?: string, staticQris?: string }} options
 * @returns {{ payload: string, isMerchantQris: boolean }}
 */
export function buildDynamicQrisPayload({
    amount,
    merchantName = 'STOKARA',
    merchantCity = 'INDONESIA',
    staticQris = '',
}) {
    const cleanAmount = Math.max(0, Math.round(Number(amount) || 0));
    const amountStr = cleanAmount > 0 ? String(cleanAmount) : '';
    const trimmedStatic = String(staticQris || '').replace(/[\r\n]+/g, '').trim();

    if (trimmedStatic.startsWith('000201')) {
        const parsed = parseTopLevelTlv(trimmedStatic);
        if (parsed && parsed.length >= 4) {
            const rebuilt = [];
            let amountInserted = false;

            for (const item of parsed) {
                if (item.tag === '63' || item.tag === '54') {
                    continue;
                }
                if (item.tag === '01') {
                    rebuilt.push(tlv('01', amountStr ? '12' : '11'));
                    continue;
                }
                if (item.tag === '58' && amountStr && !amountInserted) {
                    rebuilt.push(tlv('54', amountStr));
                    amountInserted = true;
                }
                rebuilt.push(tlv(item.tag, item.value));
            }

            if (amountStr && !amountInserted) {
                rebuilt.push(tlv('54', amountStr));
            }

            const body = `${rebuilt.join('')}6304`;
            return {
                payload: `${body}${crc16Ccitt(body)}`,
                isMerchantQris: true,
            };
        }
    }

    const name = sanitizeAscii(merchantName, 'STOKARA', 25);
    const city = sanitizeAscii(merchantCity, 'INDONESIA', 15);

    const tag26 = [
        tlv('00', 'ID.CO.STOKARA.WWW'),
        tlv('01', '936009143000000001'),
        tlv('02', 'ID1026000000001'),
        tlv('03', 'UMI'),
    ].join('');

    const tag51 = [
        tlv('00', 'ID.CO.QRIS.WWW'),
        tlv('02', 'ID1026000000001'),
        tlv('03', 'UMI'),
    ].join('');

    const parts = [
        tlv('00', '01'),
        tlv('01', amountStr ? '12' : '11'),
        tlv('26', tag26),
        tlv('51', tag51),
        tlv('52', '5411'),
        tlv('53', '360'),
    ];

    if (amountStr) {
        parts.push(tlv('54', amountStr));
    }

    parts.push(tlv('58', 'ID'));
    parts.push(tlv('59', name));
    parts.push(tlv('60', city));

    const body = `${parts.join('')}6304`;
    return {
        payload: `${body}${crc16Ccitt(body)}`,
        isMerchantQris: false,
    };
}

// ============================================================================
// Pure-JS ISO/IEC 18004 QR Code Encoder (Byte mode, EC Level L, Versions 1..20)
// ============================================================================

// [totalDataCodewords, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data]
const EC_L_TABLE = [
    null,
    [19, 7, 1, 19, 0, 0],
    [34, 10, 1, 34, 0, 0],
    [55, 15, 1, 55, 0, 0],
    [80, 20, 1, 80, 0, 0],
    [108, 26, 1, 108, 0, 0],
    [136, 18, 2, 68, 0, 0],
    [156, 20, 2, 78, 0, 0],
    [194, 24, 2, 97, 0, 0],
    [232, 30, 2, 116, 0, 0],
    [274, 18, 2, 68, 2, 69],
    [324, 20, 4, 81, 0, 0],
    [370, 24, 2, 92, 2, 93],
    [428, 26, 4, 107, 0, 0],
    [461, 30, 3, 115, 1, 116],
    [523, 22, 5, 87, 1, 88],
    [589, 24, 5, 98, 1, 99],
    [647, 28, 1, 107, 5, 108],
    [721, 30, 5, 120, 1, 121],
    [795, 28, 3, 113, 4, 114],
    [861, 28, 3, 107, 5, 108],
];

const ALIGNMENT_CENTERS = [
    [],
    [],
    [6, 18],
    [6, 22],
    [6, 26],
    [6, 30],
    [6, 34],
    [6, 22, 38],
    [6, 24, 42],
    [6, 26, 46],
    [6, 28, 50],
    [6, 30, 54],
    [6, 32, 58],
    [6, 34, 62],
    [6, 26, 46, 66],
    [6, 26, 48, 70],
    [6, 26, 50, 74],
    [6, 30, 54, 78],
    [6, 30, 56, 82],
    [6, 30, 58, 86],
    [6, 34, 62, 90],
];

// Format info 15-bit untuk EC Level L (01) dan mask 0..7
const FORMAT_BITS_L = [0x77c4, 0x72f3, 0x7daa, 0x789d, 0x662f, 0x6318, 0x6c41, 0x6976];

// GF(256) lookup tables (polinomial primitif 0x11D)
const GF_EXP = new Uint8Array(512);
const GF_LOG = new Uint8Array(256);
(() => {
    let x = 1;
    for (let i = 0; i < 255; i++) {
        GF_EXP[i] = x;
        GF_LOG[x] = i;
        x <<= 1;
        if (x & 0x100) {
            x ^= 0x11d;
        }
    }
    for (let i = 255; i < 512; i++) {
        GF_EXP[i] = GF_EXP[i - 255];
    }
})();

function gfMul(a, b) {
    return a === 0 || b === 0 ? 0 : GF_EXP[GF_LOG[a] + GF_LOG[b]];
}

function rsGeneratorPoly(degree) {
    let poly = [1];
    for (let i = 0; i < degree; i++) {
        const next = new Array(poly.length + 1).fill(0);
        const factor = GF_EXP[i];
        for (let j = 0; j < poly.length; j++) {
            next[j] ^= poly[j];
            next[j + 1] ^= gfMul(poly[j], factor);
        }
        poly = next;
    }
    return poly;
}

function rsEncode(data, ecCount) {
    const gen = rsGeneratorPoly(ecCount);
    const rem = new Uint8Array(ecCount);
    for (let i = 0; i < data.length; i++) {
        const factor = data[i] ^ rem[0];
        for (let j = 0; j < ecCount - 1; j++) {
            rem[j] = rem[j + 1] ^ gfMul(gen[j + 1], factor);
        }
        rem[ecCount - 1] = gfMul(gen[ecCount], factor);
    }
    return rem;
}

function versionInfoBits(version) {
    let d = version << 12;
    for (let i = 17; i >= 12; i--) {
        if ((d >> i) & 1) {
            d ^= 0x1f25 << (i - 12);
        }
    }
    return (version << 12) | d;
}

function selectVersion(byteLen) {
    for (let v = 1; v < EC_L_TABLE.length; v++) {
        const countBits = v <= 9 ? 8 : 16;
        const capacityBits = EC_L_TABLE[v][0] * 8;
        if (4 + countBits + byteLen * 8 <= capacityBits) {
            return v;
        }
    }
    throw new Error('Payload QRIS melebihi kapasitas QR code.');
}

function buildCodewords(bytes, version) {
    const [totalData, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data] = EC_L_TABLE[version];
    const bits = [];
    const pushBits = (val, len) => {
        for (let i = len - 1; i >= 0; i--) {
            bits.push((val >> i) & 1);
        }
    };

    // Byte mode indicator (0100) + character count
    pushBits(0b0100, 4);
    pushBits(bytes.length, version <= 9 ? 8 : 16);
    for (const b of bytes) {
        pushBits(b, 8);
    }

    const totalBits = totalData * 8;
    const term = Math.min(4, totalBits - bits.length);
    for (let i = 0; i < term; i++) {
        bits.push(0);
    }
    while (bits.length % 8 !== 0) {
        bits.push(0);
    }

    const dataCodewords = [];
    for (let i = 0; i < bits.length; i += 8) {
        let byte = 0;
        for (let j = 0; j < 8; j++) {
            byte = (byte << 1) | bits[i + j];
        }
        dataCodewords.push(byte);
    }

    const padBytes = [0xec, 0x11];
    let padIdx = 0;
    while (dataCodewords.length < totalData) {
        dataCodewords.push(padBytes[padIdx]);
        padIdx ^= 1;
    }

    // Split into EC blocks & interleave
    const dataBlocks = [];
    const ecBlocks = [];
    let offset = 0;

    for (let i = 0; i < g1Blocks; i++) {
        const block = dataCodewords.slice(offset, offset + g1Data);
        offset += g1Data;
        dataBlocks.push(block);
        ecBlocks.push(rsEncode(block, ecPerBlock));
    }
    for (let i = 0; i < g2Blocks; i++) {
        const block = dataCodewords.slice(offset, offset + g2Data);
        offset += g2Data;
        dataBlocks.push(block);
        ecBlocks.push(rsEncode(block, ecPerBlock));
    }

    const interleaved = [];
    const maxDataLen = Math.max(g1Data, g2Data);
    for (let i = 0; i < maxDataLen; i++) {
        for (const block of dataBlocks) {
            if (i < block.length) {
                interleaved.push(block[i]);
            }
        }
    }
    for (let i = 0; i < ecPerBlock; i++) {
        for (const block of ecBlocks) {
            interleaved.push(block[i]);
        }
    }

    return interleaved;
}

function makeBaseMatrix(version) {
    const size = 21 + 4 * (version - 1);
    const modules = Array.from({ length: size }, () => new Uint8Array(size));
    const isFunction = Array.from({ length: size }, () => new Uint8Array(size));

    const setFunc = (r, c, dark) => {
        if (r >= 0 && r < size && c >= 0 && c < size) {
            modules[r][c] = dark ? 1 : 0;
            isFunction[r][c] = 1;
        }
    };

    // Finder patterns + separators
    const drawFinder = (top, left) => {
        for (let dr = -1; dr <= 7; dr++) {
            for (let dc = -1; dc <= 7; dc++) {
                const r = top + dr;
                const c = left + dc;
                const inOuter = dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6;
                const onBorder = dr === 0 || dr === 6 || dc === 0 || dc === 6;
                const inCenter = dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4;
                setFunc(r, c, inOuter && (onBorder || inCenter));
            }
        }
    };
    drawFinder(0, 0);
    drawFinder(0, size - 7);
    drawFinder(size - 7, 0);

    // Alignment patterns
    const centers = ALIGNMENT_CENTERS[version];
    for (const cr of centers) {
        for (const cc of centers) {
            if (isFunction[cr][cc]) {
                continue;
            }
            for (let dr = -2; dr <= 2; dr++) {
                for (let dc = -2; dc <= 2; dc++) {
                    const dist = Math.max(Math.abs(dr), Math.abs(dc));
                    setFunc(cr + dr, cc + dc, dist !== 1);
                }
            }
        }
    }

    // Timing patterns
    for (let i = 8; i < size - 8; i++) {
        if (!isFunction[6][i]) {
            setFunc(6, i, i % 2 === 0);
        }
        if (!isFunction[i][6]) {
            setFunc(i, 6, i % 2 === 0);
        }
    }

    // Dark module + reserve format info areas
    setFunc(size - 8, 8, true);
    for (let i = 0; i < 9; i++) {
        if (i !== 6) {
            setFunc(8, i, false);
            setFunc(i, 8, false);
        }
    }
    for (let i = 0; i < 8; i++) {
        setFunc(8, size - 1 - i, false);
        if (i < 7) {
            setFunc(size - 1 - i, 8, false);
        }
    }

    // Version info (version >= 7)
    if (version >= 7) {
        const vBits = versionInfoBits(version);
        for (let i = 0; i < 18; i++) {
            const dark = ((vBits >> i) & 1) === 1;
            const r = Math.floor(i / 3);
            const c = size - 11 + (i % 3);
            setFunc(r, c, dark);
            setFunc(c, r, dark);
        }
    }

    return { size, modules, isFunction };
}

function placeData(size, modules, isFunction, codewords) {
    let bitIdx = 0;
    const totalBits = codewords.length * 8;
    let upward = true;

    for (let col = size - 1; col >= 1; col -= 2) {
        if (col === 6) {
            col = 5;
        }
        for (let step = 0; step < size; step++) {
            const row = upward ? size - 1 - step : step;
            for (let dx = 0; dx < 2; dx++) {
                const c = col - dx;
                if (isFunction[row][c]) {
                    continue;
                }
                let dark = 0;
                if (bitIdx < totalBits) {
                    dark = (codewords[bitIdx >> 3] >> (7 - (bitIdx & 7))) & 1;
                    bitIdx++;
                }
                modules[row][c] = dark;
            }
        }
        upward = !upward;
    }
}

function maskBit(mask, r, c) {
    switch (mask) {
        case 0:
            return (r + c) % 2 === 0;
        case 1:
            return r % 2 === 0;
        case 2:
            return c % 3 === 0;
        case 3:
            return (r + c) % 3 === 0;
        case 4:
            return (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
        case 5:
            return ((r * c) % 2) + ((r * c) % 3) === 0;
        case 6:
            return (((r * c) % 2) + ((r * c) % 3)) % 2 === 0;
        default:
            return (((r + c) % 2) + ((r * c) % 3)) % 2 === 0;
    }
}

function applyMaskAndFormat(size, baseModules, isFunction, mask) {
    const out = baseModules.map((row) => Uint8Array.from(row));
    for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
            if (!isFunction[r][c] && maskBit(mask, r, c)) {
                out[r][c] ^= 1;
            }
        }
    }

    const fmt = FORMAT_BITS_L[mask];
    // Top-left (row 8, cols 0..5, 7, 8) and bottom-left (col 8, rows size-1..size-7)
    for (let i = 0; i < 6; i++) {
        const bit = (fmt >> (14 - i)) & 1;
        out[8][i] = bit;
        out[size - 1 - i][8] = bit;
    }
    out[8][7] = (fmt >> 8) & 1;
    out[size - 7][8] = (fmt >> 8) & 1;
    out[8][8] = (fmt >> 7) & 1;
    out[7][8] = (fmt >> 6) & 1;
    for (let i = 0; i < 6; i++) {
        out[5 - i][8] = (fmt >> (5 - i)) & 1;
    }
    // Top-right (row 8, cols size-8..size-1 -> bits 7..0)
    for (let i = 0; i < 8; i++) {
        out[8][size - 8 + i] = (fmt >> (7 - i)) & 1;
    }

    return out;
}

function penaltyScore(size, mat) {
    let score = 0;
    let darkCount = 0;

    // Rule 1: runs of 5+ same color
    for (let r = 0; r < size; r++) {
        let runH = 1;
        let runV = 1;
        for (let c = 0; c < size; c++) {
            darkCount += mat[r][c];
            if (c > 0) {
                if (mat[r][c] === mat[r][c - 1]) {
                    runH++;
                } else {
                    if (runH >= 5) {
                        score += 3 + (runH - 5);
                    }
                    runH = 1;
                }
                if (mat[c][r] === mat[c - 1][r]) {
                    runV++;
                } else {
                    if (runV >= 5) {
                        score += 3 + (runV - 5);
                    }
                    runV = 1;
                }
            }
        }
        if (runH >= 5) {
            score += 3 + (runH - 5);
        }
        if (runV >= 5) {
            score += 3 + (runV - 5);
        }
    }

    // Rule 2: 2x2 blocks
    for (let r = 0; r < size - 1; r++) {
        for (let c = 0; c < size - 1; c++) {
            const v = mat[r][c];
            if (v === mat[r][c + 1] && v === mat[r + 1][c] && v === mat[r + 1][c + 1]) {
                score += 3;
            }
        }
    }

    // Rule 4: dark/light balance
    const pct = (darkCount * 100) / (size * size);
    score += Math.floor(Math.abs(pct - 50) / 5) * 10;

    return score;
}

/**
 * Bangun matriks QR Code (2D Uint8Array) dari string UTF-8.
 *
 * @param {string} text
 * @returns {{ size: number, modules: Uint8Array[] }}
 */
export function generateQrMatrix(text) {
    const bytes = new TextEncoder().encode(text);
    const version = selectVersion(bytes.length);
    const codewords = buildCodewords(bytes, version);
    const { size, modules, isFunction } = makeBaseMatrix(version);
    placeData(size, modules, isFunction, codewords);

    let bestMat = null;
    let bestScore = Infinity;
    for (let mask = 0; mask < 8; mask++) {
        const candidate = applyMaskAndFormat(size, modules, isFunction, mask);
        const s = penaltyScore(size, candidate);
        if (s < bestScore) {
            bestScore = s;
            bestMat = candidate;
        }
    }

    return { size, modules: bestMat };
}

/**
 * Konversi string payload menjadi data SVG path siap render (dengan quiet zone 4 modul).
 *
 * @param {string} text
 * @param {number} quietZone
 * @returns {{ viewBox: string, path: string, size: number }}
 */
export function qrToSvgData(text, quietZone = 4) {
    const { size, modules } = generateQrMatrix(text);
    const total = size + quietZone * 2;
    const cmds = [];

    for (let r = 0; r < size; r++) {
        let c = 0;
        while (c < size) {
            if (!modules[r][c]) {
                c++;
                continue;
            }
            const start = c;
            while (c < size && modules[r][c]) {
                c++;
            }
            const runLen = c - start;
            cmds.push(`M${start + quietZone},${r + quietZone}h${runLen}v1h-${runLen}z`);
        }
    }

    return {
        size: total,
        viewBox: `0 0 ${total} ${total}`,
        path: cmds.join(''),
    };
}
