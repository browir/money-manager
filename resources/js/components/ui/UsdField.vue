<script setup>
import { ref, watch } from 'vue';
import { parseUsd, usd } from '@/lib/usd';

/** Isian USD dengan sen; model = sen (number) atau null. Koma dan titik sama-sama diterima. */
defineProps({ placeholder: { type: String, default: '0' }, large: Boolean, id: String });
const model = defineModel({ type: Number });
const plain = (v) => (v == null ? '' : usd(Math.abs(v)).slice(1));
const text = ref(plain(model.value));

watch(model, (v) => {
    if (v !== parseUsd(text.value)) text.value = plain(v);
});
function onInput(e) {
    text.value = e.target.value.replace(/[^\d.,]/g, '');
    e.target.value = text.value;
    model.value = parseUsd(text.value);
}
</script>

<template>
    <span class="flex items-center gap-2 rounded-xl border border-line bg-surface px-3.5 transition-colors focus-within:border-accent-text" :class="large ? 'h-16' : 'h-11'">
        <span class="text-muted" :class="large ? 'text-2xl' : 'text-[15px]'">$</span>
        <input
            :id="id"
            :value="text"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            maxlength="16"
            class="min-w-0 flex-1 bg-transparent tnum outline-none placeholder:text-muted/60"
            :class="large ? 'text-[32px] font-semibold tracking-tight' : 'text-base'"
            :placeholder="placeholder"
            @input="onInput"
            @blur="text = plain(model)"
        />
    </span>
</template>
