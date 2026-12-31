<script setup>
import { useTradingPrivacy } from '@/composables/useTradingPrivacy';
import { usd, usdShort } from '@/lib/usd';

/** Nominal USD (dalam sen). Disembunyikan lewat tombol mata di halaman Trading. */
defineProps({
    value: { type: Number, default: 0 },
    sign: { type: Boolean, default: false },
    short: { type: Boolean, default: false },
});
const hidden = useTradingPrivacy();
</script>

<template>
    <span class="amount tnum whitespace-nowrap" :aria-label="hidden ? 'Nominal disembunyikan' : undefined">{{
        hidden ? (short ? '•••' : '$••••••') : (short ? usdShort : usd)(value, { sign })
    }}</span>
</template>
