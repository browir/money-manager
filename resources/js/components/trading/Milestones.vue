<script setup>
import { Check, Flag } from 'lucide-vue-next';
import { computed } from 'vue';
import Usd from '@/components/ui/Usd.vue';
import { progress } from '@/lib/trading';

const props = defineProps({ account: { type: Object, required: true } });
const p = computed(() => progress(props.account));
const pct = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });

/* Batang: garis tengah = balance awal. Kiri = drawdown (skala: sebesar target), kanan = menuju target. */
const bar = computed(() => {
    const down = p.value.drawdown > 0;
    const zero = down ? 35 : 0;
    const size = down ? Math.min(35, (p.value.drawdown / p.value.goal) * 35) : p.value.percent;
    return { zero, left: down ? zero - size : 0, width: size, down };
});
</script>

<template>
    <section class="card p-4 md:p-5">
        <div class="mb-4 flex items-baseline justify-between gap-3">
            <h2 class="section-title">Milestone target</h2>
            <span class="text-small text-muted">{{ pct.format(account.target_percent) }}% = <Usd :value="p.goal" /></span>
        </div>

        <p v-if="p.next" class="text-[15px]">
            Kurang <Usd :value="p.next.at - account.balance" class="font-semibold" /> untuk
            <span class="font-semibold">{{ p.next.label === 'Target' ? 'capai target' : p.next.label === 'Balik modal' ? 'balik modal' : `${p.next.label} target` }}</span>
        </p>
        <p v-else class="text-[15px] font-semibold text-pos">Target tercapai!</p>

        <div class="relative mt-4 h-2.5 rounded-full bg-sunken" role="img" :aria-label="bar.down ? 'Sedang drawdown' : `${pct.format(p.percent)}% menuju target`">
            <span
                class="absolute inset-y-0 rounded-full transition-[left,width] duration-500 ease-out-soft"
                :class="bar.down ? 'bg-neg' : 'bg-pos'"
                :style="{ left: bar.left + '%', width: bar.width + '%' }"
            />
            <span v-if="bar.down" class="absolute -inset-y-1 w-0.5 rounded bg-ink-2" :style="{ left: bar.zero + '%' }" />
        </div>
        <div class="relative mt-1.5 h-4 text-tiny text-muted">
            <span v-if="bar.down" class="absolute -translate-x-1/2" :style="{ left: bar.zero + '%' }"><Usd :value="account.start_balance" /></span>
            <span v-else class="absolute left-0"><Usd :value="account.start_balance" /></span>
            <span class="absolute right-0"><Usd :value="account.start_balance + p.goal" /></span>
        </div>

        <ol class="mt-4 grid grid-cols-5 gap-1">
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
