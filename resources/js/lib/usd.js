const MINUS = '−';
const whole = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const cents2 = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const oneDecimal = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });

const prefix = (v, sign) => (v < 0 ? MINUS : sign && v > 0 ? '+' : '');

/** Sen USD -> "$46.522,89"; sen disembunyikan bila bulat: "$50.000". */
export function usd(value, { sign = false } = {}) {
    const v = Math.round(Number(value) || 0);
    const abs = Math.abs(v);
    return prefix(v, sign) + '$' + (abs % 100 ? cents2 : whole).format(abs / 100);
}

/** Untuk kotak kalender yang sempit: "+$500", "−$3.477", "+$12,3k". */
export function usdShort(value, { sign = false } = {}) {
    const v = Math.round(Number(value) || 0);
    const abs = Math.abs(v) / 100;
    const body = abs >= 10_000 ? oneDecimal.format(abs / 1000) + 'k' : (abs < 10 ? oneDecimal : whole).format(abs);
    return prefix(v, sign) + '$' + body;
}

/**
 * Teks isian -> sen (null bila kosong). Menerima gaya Indonesia dan Inggris:
 * "46.522,89", "46,522.89", "45,5", "50.000". Satu pemisah diikuti 1–2 angka = desimal.
 */
export function parseUsd(text) {
    const s = String(text ?? '').replace(/[^\d.,]/g, '');
    if (!/\d/.test(s)) return null;
    const last = Math.max(s.lastIndexOf('.'), s.lastIndexOf(','));
    if (last < 0) return Number(s) * 100;
    const mixed = s.includes('.') && s.includes(',');
    const repeated = s.split(s[last]).length > 2;
    const tail = s.slice(last + 1);
    const decimal = !repeated && tail.length <= 2 ? true : mixed && !repeated;
    const int = Number((decimal ? s.slice(0, last) : s).replace(/[.,]/g, '') || 0);
    return int * 100 + (decimal ? Math.round(Number('0.' + (tail || '0')) * 100) : 0);
}
