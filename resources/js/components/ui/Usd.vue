<script setup>
import { usePrivacy } from '@/composables/usePrivacy';
import { usd, usdShort } from '@/lib/usd';

/** Nominal USD (dalam sen). Ikut mode privasi seperti komponen Money. */
defineProps({
    value: { type: Number, default: 0 },
    sign: { type: Boolean, default: false },
    short: { type: Boolean, default: false },
});
const hidden = usePrivacy();
</script>

<template>
    <span class="amount tnum whitespace-nowrap" :aria-label="hidden ? 'Nominal disembunyikan' : undefined">{{
        hidden ? (short ? '•••' : '$••••••') : (short ? usdShort : usd)(value, { sign })
    }}</span>
</template>
