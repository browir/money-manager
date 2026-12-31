<script setup>
import { Check, Flag, ShieldAlert } from 'lucide-vue-next';
import { computed } from 'vue';
import Usd from '@/components/ui/Usd.vue';
import { progress } from '@/lib/trading';

const props = defineProps({ account: { type: Object, required: true } });
defineEmits(['edit']);
const p = computed(() => progress(props.account));
const pct = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const NEXT = { 'Balik modal': 'balik modal', Target: 'capai target' };
</script>

<template>
    <section class="card p-4 md:p-5">
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 class="section-title">Milestone</h2>
            <button type="button" class="-my-2 min-h-10 text-[13px] text-accent-text hover:underline" @click="$emit('edit')">Ubah persen</button>
        </div>

        <template v-if="p.goal">
            <p v-if="p.next" class="text-[15px]">
                Kurang <Usd :value="p.next.at - account.balance" class="font-semibold" /> untuk
                <span class="font-semibold">{{ NEXT[p.next.label] ?? `${p.next.label} target` }}</span>
            </p>
            <p v-else class="text-[15px] font-semibold text-pos">Target tercapai!</p>
        </template>

        <!-- Batas drawdown | balance awal | target -->
        <div class="relative mt-4 h-2.5 rounded-full bg-sunken" aria-hidden="true">
            <span
                class="absolute inset-y-0 rounded-full transition-[left,width] duration-500 ease-out-soft"
                :class="p.gain < 0 ? 'bg-neg' : 'bg-pos'"
                :style="{ left: p.bar.left + '%', width: p.bar.width + '%' }"
            />
            <span v-if="p.bar.zero" class="absolute -inset-y-1 w-0.5 -translate-x-1/2 rounded bg-ink-2" :style="{ left: p.bar.zero + '%' }" />
        </div>
        <div class="mt-2 flex justify-between gap-2 text-tiny text-muted">
            <span v-if="p.limit">Batas {{ pct.format(account.max_drawdown_percent) }}%<Usd :value="account.start_balance - p.limit" class="block font-medium text-neg" /></span>
            <span :class="p.limit && 'text-center'">Awal<Usd :value="account.start_balance" class="block font-medium text-ink-2" /></span>
            <span v-if="p.goal" class="text-right">Target {{ pct.format(account.target_percent) }}%<Usd :value="account.start_balance + p.goal" class="block font-medium text-pos" /></span>
        </div>

        <div v-if="p.limit" class="mt-4 flex items-center gap-3 rounded-2xl px-3.5 py-3" :class="p.used >= 75 ? 'bg-neg/12' : 'bg-sunken'">
            <ShieldAlert class="size-5 shrink-0" :class="p.used >= 75 ? 'text-neg' : 'text-muted'" />
            <p v-if="p.room > 0" class="text-[14px] leading-snug">
                Sisa ruang drawdown <Usd :value="p.room" class="font-semibold" />
                <span class="block text-small text-muted">Terpakai {{ pct.format(Math.round(p.used)) }}% dari <Usd :value="p.limit" /></span>
            </p>
            <p v-else class="text-[14px] font-semibold text-neg">Batas drawdown sudah tersentuh</p>
        </div>

        <ol v-if="p.steps.length" class="mt-4 grid grid-cols-5 gap-1">
            <li v-for="s in p.steps" :key="s.label" class="flex flex-col items-center gap-1.5 text-center">
                <span
                    class="grid size-8 place-items-center rounded-full border"
                    :class="s.done ? 'border-transparent bg-pos text-surface' : s === p.next ? 'border-accent-text bg-accent-soft text-accent-text' : 'border-line text-muted'"
                >
                    <Check v-if="s.done" class="size-4" :stroke-width="2.6" />
                    <Flag v-else class="size-3.5" />
                </span>
                <span class="flex min-h-[2.5em] items-center text-tiny leading-tight font-medium" :class="s.done || s === p.next ? 'text-ink' : 'text-muted'">{{ s.label }}</span>
                <Usd :value="s.at" class="text-2xs text-muted" />
            </li>
        </ol>
    </section>
</template>
