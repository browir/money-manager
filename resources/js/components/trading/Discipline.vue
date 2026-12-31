<script setup>
import { Check, Flame } from 'lucide-vue-next';
import { computed } from 'vue';
import DisciplineCheck from '@/components/trading/DisciplineCheck.vue';
import { today } from '@/lib/dates';
import { STREAKS, streaks } from '@/lib/trading';

const props = defineProps({ days: { type: Object, required: true } });
const streak = computed(() => streaks(props.days, today()));
const next = computed(() => STREAKS.find((n) => n > streak.value.current));
// Satu baris: pencapaian yang dekat dengan posisi sekarang.
const shown = computed(() => {
    const at = STREAKS.indexOf(next.value ?? STREAKS.at(-1));
    const from = Math.min(Math.max(0, at - 2), STREAKS.length - 5);
    return STREAKS.slice(from, from + 5);
});
</script>

<template>
    <section class="card p-4 md:p-5">
        <div class="flex items-center gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-full" :class="streak.current ? 'bg-warn/15 text-warn' : 'bg-sunken text-muted'">
                <Flame class="size-5" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="text-[17px] leading-tight font-semibold">{{ streak.current }} hari disiplin</p>
                <p class="mt-0.5 text-small text-muted">
                    <template v-if="next">{{ next - streak.current }} hari lagi ke {{ next }} hari</template>
                    <template v-if="streak.best > streak.current"> · terbaik {{ streak.best }}</template>
                </p>
            </div>
        </div>

        <ol class="mt-4 grid grid-cols-5 gap-1.5" aria-label="Pencapaian disiplin">
            <li
                v-for="n in shown"
                :key="n"
                class="flex h-9 items-center justify-center gap-1 rounded-xl text-small font-medium"
                :class="streak.current >= n ? 'bg-pos/15 text-pos' : n === next ? 'bg-accent-soft text-accent-text' : 'bg-sunken text-muted'"
            >
                <Check v-if="streak.current >= n" class="size-3.5" :stroke-width="2.6" />{{ n }} hr
            </li>
        </ol>

        <div class="mt-4 border-t border-line pt-4">
            <DisciplineCheck :days="days" :day="today()" />
        </div>
    </section>
</template>
