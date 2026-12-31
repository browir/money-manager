<script setup>
import { Check, ChevronLeft, ChevronRight, X } from 'lucide-vue-next';
import { computed } from 'vue';
import Usd from '@/components/ui/Usd.vue';
import { currentMonth, daysInMonth, fromIso, monthLabel, shiftMonth, today } from '@/lib/dates';
import { summarize } from '@/lib/trading';

const props = defineProps({
    trades: { type: Array, required: true }, // semua catatan akun terpilih
    days: { type: Object, required: true }, // tanda disiplin
});
const month = defineModel('month', { type: String, required: true });
const selected = defineModel('selected', { type: String, default: null });

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const todayIso = today();
const byDay = computed(() => {
    const out = {};
    for (const t of props.trades) if (t.side && t.traded_on.startsWith(month.value)) out[t.traded_on] = (out[t.traded_on] ?? 0) + t.pnl;
    return out;
});
const summary = computed(() => summarize(props.trades.filter((t) => t.traded_on.startsWith(month.value))));
const cells = computed(() => {
    const offset = (fromIso(month.value + '-01').getDay() + 6) % 7;
    const blanks = Array.from({ length: offset }, () => null);
    return [...blanks, ...Array.from({ length: daysInMonth(month.value) }, (_, i) => `${month.value}-${String(i + 1).padStart(2, '0')}`)];
});
const canNext = computed(() => month.value < currentMonth());

function go(step) {
    if (step > 0 && !canNext.value) return;
    selected.value = null;
    month.value = shiftMonth(month.value, step);
}
const tone = (v) => (v == null ? '' : v > 0 ? 'bg-pos/15 text-pos' : v < 0 ? 'bg-neg/15 text-neg' : 'bg-sunken text-ink-2');
</script>

<template>
    <section class="card p-3 md:p-5">
        <div class="mb-1 flex items-center justify-between">
            <button type="button" class="icon-btn" aria-label="Bulan sebelumnya" @click="go(-1)"><ChevronLeft class="size-[18px]" /></button>
            <h2 class="text-[15px] font-medium capitalize">{{ monthLabel(month) }}</h2>
            <button type="button" class="icon-btn disabled:opacity-30" aria-label="Bulan berikutnya" :disabled="!canNext" @click="go(1)">
                <ChevronRight class="size-[18px]" />
            </button>
        </div>
        <p class="mb-3 text-center text-small text-muted">
            <template v-if="summary.count">
                <Usd :value="summary.total" sign class="font-semibold" :class="summary.total > 0 ? 'text-pos' : summary.total < 0 && 'text-neg'" />
                · {{ summary.count }} trade<template v-if="summary.winRate !== null"> · menang {{ summary.winRate }}%</template>
            </template>
            <template v-else>Belum ada trade di bulan ini</template>
        </p>

        <div class="grid grid-cols-7 gap-1 text-center text-tiny font-medium text-muted">
            <span v-for="w in WEEKDAYS" :key="w" class="pb-1">{{ w }}</span>
        </div>
        <div class="grid grid-cols-7 gap-0.5 md:gap-1">
            <template v-for="(iso, i) in cells" :key="iso ?? 'x' + i">
                <span v-if="!iso" />
                <button
                    v-else
                    type="button"
                    class="relative flex h-14 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl transition-transform active:scale-95 disabled:opacity-35 md:h-16"
                    :class="[tone(byDay[iso]), selected === iso ? 'ring-2 ring-accent-text' : iso === todayIso && 'ring-1 ring-line-strong']"
                    :disabled="iso > todayIso"
                    :aria-pressed="selected === iso"
                    :aria-label="iso"
                    @click="selected = selected === iso ? null : iso"
                >
                    <span class="text-small leading-none tnum" :class="byDay[iso] == null ? 'text-ink-2' : 'text-ink'">{{ Number(iso.slice(8)) }}</span>
                    <Usd v-if="byDay[iso] != null" :value="byDay[iso]" short sign class="text-2xs leading-none font-semibold tracking-tighter md:text-small" />
                    <component
                        :is="days[iso] ? Check : X"
                        v-if="iso in days"
                        class="absolute top-1 right-1 size-2.5"
                        :class="days[iso] ? 'text-pos' : 'text-neg'"
                        :stroke-width="3.5"
                        :aria-label="days[iso] ? 'Disiplin' : 'Tidak disiplin'"
                    />
                </button>
            </template>
        </div>
    </section>
</template>
