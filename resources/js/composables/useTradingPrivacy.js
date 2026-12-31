import { useStorage } from '@vueuse/core';

/** Sembunyikan nominal di halaman Trading. Sengaja terpisah dari usePrivacy (keuangan rupiah). */
const hidden = useStorage('sisih:private-trading', false);

export function toggleTradingPrivacy() {
    hidden.value = !hidden.value;
    navigator.vibrate?.(6);
}

export function useTradingPrivacy() {
    return hidden;
}
