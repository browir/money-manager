<script setup>
import { Head } from '@inertiajs/vue3';
import { ArrowDownRight, ArrowUpRight, Eye, EyeOff, Pencil, Plus, Scale, TrendingUp } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AccountSheet from '@/components/trading/AccountSheet.vue';
import Discipline from '@/components/trading/Discipline.vue';
import DisciplineCheck from '@/components/trading/DisciplineCheck.vue';
import Milestones from '@/components/trading/Milestones.vue';
import PnlCalendar from '@/components/trading/PnlCalendar.vue';
import TradeSheet from '@/components/trading/TradeSheet.vue';
import Usd from '@/components/ui/Usd.vue';
import { useShortcuts } from '@/composables/useShortcuts';
import { toggleTradingPrivacy, useTradingPrivacy } from '@/composables/useTradingPrivacy';
import { currentMonth, dayLabel, today } from '@/lib/dates';
import { progress } from '@/lib/trading';

const props = defineProps({ tradingAccounts: Array, trades: Array, discipline: Object });

const hidden = useTradingPrivacy();
useShortcuts({ h: toggleTradingPrivacy }); // sama seperti H di Beranda

const KEY = 'sisih:trading';
const read = () => {
    try {
        return Number(localStorage.getItem(KEY));
    } catch {
        return 0;
    }
};
const accountId = ref(read());
const account = computed(() => props.tradingAccounts.find((a) => a.id === accountId.value) ?? props.tradingAccounts[0] ?? null);
watch(accountId, (id) => {
    try {
        localStorage.setItem(KEY, id);
    } catch {
        // Penyimpanan diblokir: pilihan berlaku untuk sesi ini saja.
    }
});

const month = ref(currentMonth());
const day = ref(null);
const tradeSheet = ref(null);
const accountSheet = ref(null);

const accountTrades = computed(() => props.trades.filter((t) => t.account_id === account.value?.id));
const p = computed(() => progress(account.value));
const pct = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });

/** Jurnal bulan (atau hari) terpilih, dikelompokkan per tanggal. */
const groups = computed(() => {
    const out = new Map();
    for (const t of accountTrades.value) {
        if (day.value ? t.traded_on !== day.value : !t.traded_on.startsWith(month.value)) continue;
        if (!out.has(t.traded_on)) out.set(t.traded_on, []);
        out.get(t.traded_on).push(t);
    }
    return [...out];
});
const add = () => tradeSheet.value.open({ accountId: account.value.id, day: day.value });
</script>

<template>
    <Head title="Trading" />

    <header class="mb-5 flex items-center justify-between gap-4">
        <h1 class="page-title">Trading</h1>
        <button type="button" class="btn btn-quiet" @click="accountSheet.open()"><Plus class="size-4" /> Akun</button>
    </header>

    <div v-if="!account" class="card px-4 py-14 text-center">
        <span class="mx-auto mb-3 grid size-12 place-items-center rounded-full bg-accent-soft text-accent-text"><TrendingUp class="size-5" /></span>
        <p class="mb-1 text-[15px] font-medium">Belum ada akun trading</p>
        <p class="mb-5 text-sm text-muted">Saldo dalam USD, terpisah dari total saldo rupiahmu.</p>
        <button type="button" class="btn btn-primary" @click="accountSheet.open()">Tambah akun</button>
    </div>

    <template v-else>
        <div v-if="tradingAccounts.length > 1" class="no-scrollbar -mx-4 mb-4 flex gap-2 overflow-x-auto px-4">
            <button v-for="a in tradingAccounts" :key="a.id" type="button" class="chip" :aria-pressed="a.id === account.id" @click="accountId = a.id">{{ a.name }}</button>
        </div>

        <section class="hero-card mb-5 p-5 md:p-7">
            <div class="flex items-start justify-between gap-3">
                <div class="-mt-1 flex min-w-0 items-center gap-1">
                    <p class="truncate text-[13px] font-medium text-(--hero-muted)">{{ account.name }}</p>
                    <button
                        type="button"
                        class="flex size-10 shrink-0 items-center justify-center rounded-full text-(--hero-muted) transition-colors hover:bg-white/10 hover:text-(--hero-fg)"
                        :aria-label="hidden ? 'Tampilkan saldo trading' : 'Sembunyikan saldo trading'"
                        :aria-pressed="hidden"
                        @click="toggleTradingPrivacy"
                    >
                        <component :is="hidden ? EyeOff : Eye" class="size-[18px]" />
                    </button>
                </div>
                <button type="button" class="hero-glass -mt-1 -mr-1 grid size-10 place-items-center rounded-full" aria-label="Ubah akun trading" @click="accountSheet.open(account)">
                    <Pencil class="size-4" />
                </button>
            </div>
            <Usd :value="account.balance" class="mt-1 block text-[34px] leading-none font-semibold tracking-[-0.035em] md:text-[42px]" />
            <p class="mt-3 text-[13px]" :class="p.gain < 0 ? 'text-(--hero-neg)' : 'text-(--hero-pos)'">
                {{ p.gain < 0 ? 'Drawdown' : 'Profit' }} <Usd :value="Math.abs(p.gain)" class="font-semibold" />
                ({{ pct.format((Math.abs(p.gain) / account.start_balance) * 100) }}%) dari <Usd :value="account.start_balance" />
            </p>
            <button type="button" class="mt-5 flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-white text-[15px] font-semibold text-[#1d3658] transition active:scale-[0.98] md:w-56" @click="add">
                <Plus class="size-[18px]" :stroke-width="2.4" /> Catat trade
            </button>
        </section>

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
            <div class="contents lg:flex lg:flex-col lg:gap-5">
                <Discipline :days="discipline" class="max-lg:order-1" />
                <Milestones v-if="account.target_percent || account.max_drawdown_percent" :account="account" class="max-lg:order-2" @edit="accountSheet.open(account)" />
            </div>
            <div class="contents lg:flex lg:flex-col lg:gap-5">
                <PnlCalendar v-model:month="month" v-model:selected="day" :trades="accountTrades" :days="discipline" class="max-lg:order-3" />

                <section class="max-lg:order-4">
                    <div class="mb-3 flex min-h-8 items-center justify-between px-1">
                        <h2 class="section-title">Jurnal{{ day ? ` · ${dayLabel(day)}` : '' }}</h2>
                        <button v-if="day" type="button" class="min-h-8 text-[13px] text-accent-text" @click="day = null">Lihat sebulan</button>
                    </div>

                    <DisciplineCheck v-if="day && day !== today()" :days="discipline" :day="day" class="card mb-3 p-4" />

                    <div v-if="!groups.length" class="card px-4 py-8 text-center text-sm text-muted">
                        <p>{{ day ? 'Tidak ada trade di hari ini.' : 'Belum ada jurnal bulan ini.' }}</p>
                        <button type="button" class="btn btn-quiet mt-4" @click="add">Catat trade</button>
                    </div>

                    <div v-for="[date, items] in groups" :key="date" class="mb-4">
                        <h3 v-if="!day" class="mb-2 px-1 text-small font-medium text-ink-2">{{ dayLabel(date) }}</h3>
                        <ul class="card px-4">
                            <li v-for="t in items" :key="t.id" class="border-b border-line last:border-b-0">
                                <button type="button" class="flex w-full items-start gap-3 py-3 text-left" @click="tradeSheet.open({ trade: t })">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-sunken text-ink-2">
                                        <component :is="t.side === 'buy' ? ArrowUpRight : t.side === 'sell' ? ArrowDownRight : Scale" class="size-[18px]" />
                                    </span>
                                    <span class="min-w-0 flex-1 self-center">
                                        <span class="block truncate text-[15px] leading-tight font-medium">
                                            {{ t.side ? [t.side === 'buy' ? 'Buy' : 'Sell', t.pair].filter(Boolean).join(' ') : 'Penyesuaian saldo' }}
                                        </span>
                                        <span v-if="t.reason" class="mt-1 line-clamp-2 text-[13px] leading-snug text-muted">{{ t.reason }}</span>
                                        <span v-if="t.evaluation" class="mt-1 line-clamp-3 text-[13px] leading-snug text-ink-2"><span class="font-medium">Evaluasi:</span> {{ t.evaluation }}</span>
                                    </span>
                                    <Usd :value="t.pnl" sign class="self-center text-[15px] font-semibold" :class="!t.side ? 'text-ink-2' : t.pnl > 0 ? 'text-pos' : t.pnl < 0 && 'text-neg'" />
                                </button>
                            </li>
                        </ul>
                    </div>
                </section>
            </div>
        </div>
    </template>

    <TradeSheet ref="tradeSheet" :accounts="tradingAccounts" :trades="trades" />
    <AccountSheet ref="accountSheet" />
</template>
