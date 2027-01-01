<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { useIntersectionObserver, useMediaQuery } from '@vueuse/core';
import {
    ArrowDownLeft, ArrowDownRight, ArrowRightLeft, ArrowUpRight, Eye, EyeOff, Mic, Plus, ReceiptText, Search, Siren, Sun,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';
import CategoryBreakdown from '@/components/CategoryBreakdown.vue';
import DailyChart from '@/components/DailyChart.vue';
import DueRecurring from '@/components/DueRecurring.vue';
import TransactionGroups from '@/components/TransactionGroups.vue';
import IconTile from '@/components/ui/IconTile.vue';
import Money from '@/components/ui/Money.vue';
import MonthSwitcher from '@/components/ui/MonthSwitcher.vue';
import { togglePrivacy, usePrivacy } from '@/composables/usePrivacy';
import { openQuickAdd } from '@/composables/useQuickAdd';
import { openVoice } from '@/composables/useVoice';
import { useLedger } from '@/composables/useLedger';
import { useShortcuts } from '@/composables/useShortcuts';
import { daysBetween, monthLabel, shiftMonth, today } from '@/lib/dates';
import { usePeriod } from '@/composables/usePeriod';
import { ACCOUNT_TYPES, accountIcon } from '@/lib/icons';
import { color, tint } from '@/lib/palette';
import SisihMark from '@/components/ui/SisihMark.vue';

const props = defineProps({
    month: String,
    totals: Object,
    byCategory: Array,
    daily: Array,
    recent: Array,
    due: { type: Array, default: () => [] }, // jadwal berulang yang jatuh tempo
});

const page = usePage();
const { activeAccounts, categories, netWorth } = useLedger();
const hidden = usePrivacy();
const peek = ref(false);
const wide = useMediaQuery('(min-width: 768px)');

/* ---- Sapaan ---- */
const name = computed(() => page.props.auth.user?.name ?? '');
const firstName = computed(() => name.value.split(' ')[0]);
const initials = computed(() =>
    name.value
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toUpperCase(),
);
const greeting = (() => {
    const h = new Date().getHours();
    if (h < 11) return 'Selamat pagi';
    if (h < 15) return 'Selamat siang';
    if (h < 19) return 'Selamat sore';
    return 'Selamat malam';
})();
const todayLong = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date());

/* ---- Bulan ---- */
const period = usePeriod();
const isCurrentMonth = computed(() => props.month === period.current.value);
const net = computed(() => props.totals.income - props.totals.expense);

function delta(now, before) {
    // Periode berjalan yang masih kosong: "turun 100%" tidak berarti apa-apa.
    if (!before || (isCurrentMonth.value && !now)) return null;
    return Math.round(((now - before) / before) * 100);
}
const incomeDelta = computed(() => delta(props.totals.income, props.totals.prevIncome));
const expenseDelta = computed(() => delta(props.totals.expense, props.totals.prevExpense));
const prevLabel = computed(() => monthLabel(shiftMonth(props.month, -1), { withYear: false }).slice(0, 3));

/** Porsi pemasukan yang sudah terpakai. */
const spentRatio = computed(() => (props.totals.income ? props.totals.expense / props.totals.income : null));
const ratioText = computed(() => {
    if (spentRatio.value === null) return props.totals.expense ? 'Belum ada pemasukan' : 'Belum ada catatan';
    const pct = Math.round(spentRatio.value * 100);
    return pct > 100 ? `Melebihi pemasukan ${pct - 100}%` : `Terpakai ${pct}% dari pemasukan`;
});

/* ---- Wawasan hari ini (hanya bulan berjalan) ---- */
const todayStat = computed(() => {
    if (!isCurrentMonth.value) return null;
    const index = props.daily.findIndex((d) => d.date === today());
    if (index < 0) return null;
    const spent = props.daily[index].expense;
    const before = props.daily.slice(0, index);
    const avg = before.length ? before.reduce((s, d) => s + d.expense, 0) / before.length : 0;
    return { spent, avg, diff: avg ? Math.round(((spent - avg) / avg) * 100) : null };
});

/* ---- Anggaran bulan berjalan (budget & spent per kategori dari server) ----
   Kategori darurat tidak ikut: pengeluarannya tidak mengurangi anggaran bulanan.
   Kategori yang dikeluarkan dari jatah harian punya alokasi sendiri, jadi dihitung terpisah. */
const budget = computed(() => {
    if (!isCurrentMonth.value) return null;
    const regular = categories.value.filter((c) => c.type === 'expense' && !c.urgent);
    const list = regular.filter((c) => c.daily && c.budget);
    if (!list.length) return null;
    const total = list.reduce((s, c) => s + c.budget, 0);
    const spent = list.reduce((s, c) => s + c.spent, 0);
    const left = total - spent;
    const daysLeft = daysBetween(today(), period.range(props.month).end);
    return {
        total,
        spent,
        left,
        daysLeft,
        perDay: left > 0 ? Math.floor(left / daysLeft) : 0,
        ratio: spent / total,
        overCount: list.filter((c) => c.spent > c.budget).length,
        separate: regular.filter((c) => !c.daily).reduce((s, c) => s + c.spent, 0),
        urgent: categories.value.filter((c) => c.urgent).reduce((s, c) => s + c.spent, 0),
    };
});

/* ---- Bilah mini saat saldo utama tergulir keluar layar (HP) ---- */
const hero = ref(null);
const heroVisible = ref(true);
useIntersectionObserver(hero, ([entry]) => (heroVisible.value = entry.isIntersecting), { rootMargin: '-56px 0px 0px 0px' });

const quickActions = computed(() => [
    { label: 'Keluar', icon: ArrowUpRight, run: () => openQuickAdd({ type: 'expense' }) },
    { label: 'Masuk', icon: ArrowDownLeft, run: () => openQuickAdd({ type: 'income' }) },
    { label: 'Transfer', icon: ArrowRightLeft, run: () => openQuickAdd({ type: 'transfer' }) },
    ...(page.props.features?.voice ? [{ label: 'LAX', icon: Mic, run: openVoice }] : []),
]);

/** Latar kartu akun: gradasi warna identitas di atas permukaan. */
const accountBg = (key) => `linear-gradient(150deg, ${tint(key, 20)}, ${tint(key, 5)}), var(--surface)`;

function changeMonth(month) {
    router.get(route('dashboard'), month === period.current.value ? {} : { month }, { preserveState: true, preserveScroll: true });
}

useShortcuts({
    arrowleft: () => changeMonth(shiftMonth(props.month, -1)),
    arrowright: () => props.month < period.current.value && changeMonth(shiftMonth(props.month, 1)),
    h: togglePrivacy,
});
</script>

<template>
    <Head title="Beranda" />

    <!-- Bilah mini (HP) -->
    <Teleport to="body">
    <Transition name="minibar">
        <div v-if="!heroVisible" class="fixed inset-x-0 top-0 z-20 border-b border-line bg-paper/85 pt-safe backdrop-blur-xl md:hidden">
            <div class="flex h-12 items-center gap-3 px-4">
                <span class="text-[13px] text-muted">Total saldo</span>
                <Money :value="netWorth" class="flex-1 text-right text-[15px] font-semibold tnum" :class="netWorth < 0 && 'text-neg'" />
                <button type="button" class="icon-btn -mr-2 size-8" :aria-label="hidden ? 'Tampilkan nominal' : 'Sembunyikan nominal'" @click="togglePrivacy">
                    <EyeOff v-if="hidden" class="size-4" />
                    <Eye v-else class="size-4" />
                </button>
            </div>
        </div>
    </Transition>
    </Teleport>

    <!-- Bilah atas -->
    <header class="mb-5 flex items-center gap-3 md:mb-7">
        <Link
            :href="route('settings')"
            class="grid size-10 shrink-0 place-items-center rounded-full bg-accent-soft text-[14px] font-semibold text-accent-text ring-2 ring-surface transition active:scale-95"
            aria-label="Pengaturan"
        >
            {{ initials || 'S' }}
        </Link>
        <div class="min-w-0 flex-1">
            <p class="truncate text-[15px] leading-tight font-semibold">{{ greeting }}, {{ firstName }}</p>
            <p class="mt-0.5 text-small text-muted first-letter:uppercase">{{ todayLong }}</p>
        </div>
        <Link :href="route('transactions.index')" class="icon-btn -mr-2 md:hidden" aria-label="Cari transaksi">
            <Search class="size-5" />
        </Link>
    </header>

    <!-- Kartu saldo utama -->
    <section ref="hero" class="hero-card mb-7 p-5 md:mb-9 md:p-7">
        <!-- Ornamen: cahaya + logo besar samar -->
        <span class="absolute -top-24 -right-20 -z-10 size-64 rounded-full bg-white/10 blur-3xl" aria-hidden="true" />
        <SisihMark class="absolute -right-8 -bottom-14 -z-10 size-56 text-white opacity-[0.07] md:right-6 md:-bottom-20 md:size-72" />

        <div class="flex flex-col gap-6 md:flex-row md:items-end md:justify-between md:gap-10">
            <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <p class="text-[13px] font-medium text-(--hero-muted)">Total saldo</p>
                    <button
                        type="button"
                        class="flex size-7 items-center justify-center rounded-full text-(--hero-muted) transition-colors hover:bg-white/10 hover:text-(--hero-fg)"
                        :aria-pressed="hidden"
                        :aria-label="hidden ? 'Tampilkan nominal' : 'Sembunyikan nominal'"
                        :title="hidden ? 'Tampilkan nominal (H)' : 'Sembunyikan nominal (H)'"
                        @click="togglePrivacy"
                    >
                        <EyeOff v-if="hidden" class="size-4" />
                        <Eye v-else class="size-4" />
                    </button>
                </div>
                <!-- Mode privasi: tahan untuk mengintip saldo sebentar. -->
                <p
                    class="mt-1.5 text-[40px] leading-none font-semibold tracking-[-0.04em] select-none md:text-[54px]"
                    :class="[netWorth < 0 && 'text-(--hero-neg)', hidden && 'cursor-pointer']"
                    :title="hidden ? 'Tahan untuk melihat' : undefined"
                    @pointerdown="peek = hidden"
                    @pointerup="peek = false"
                    @pointerleave="peek = false"
                    @pointercancel="peek = false"
                    @contextmenu="hidden && $event.preventDefault()"
                >
                    <Money :value="netWorth" animate split-currency :reveal="peek" />
                </p>
                <p v-if="hidden" class="mt-2 text-tiny text-(--hero-muted)">Tahan angka untuk mengintip</p>
                <div class="mt-4 flex flex-wrap items-center gap-2 text-small">
                    <span
                        v-if="isCurrentMonth && net !== 0"
                        class="hero-glass inline-flex items-center gap-1 rounded-full px-2.5 py-1 font-semibold"
                        :class="net > 0 ? 'text-(--hero-pos)' : 'text-(--hero-neg)'"
                    >
                        <component :is="net > 0 ? ArrowUpRight : ArrowDownRight" class="size-3.5" :stroke-width="2.4" />
                        <Money :value="Math.abs(net)" />
                        <span class="font-normal text-(--hero-muted)">{{ period.thisLabel.value }}</span>
                    </span>
                    <Link
                        :href="route('accounts.index')"
                        class="hero-glass rounded-full px-2.5 py-1 text-(--hero-muted) transition-colors hover:text-(--hero-fg)"
                    >
                        {{ activeAccounts.length }} akun
                    </Link>
                </div>
            </div>

            <!-- Aksi cepat -->
            <div
                class="grid gap-2 md:shrink-0"
                :class="quickActions.length > 3 ? 'grid-cols-4 md:w-[400px]' : 'grid-cols-3 md:w-[330px]'"
            >
                <button
                    v-for="action in quickActions"
                    :key="action.label"
                    type="button"
                    class="hero-glass flex flex-col items-center gap-1.5 rounded-2xl pt-3 pb-2.5 transition hover:bg-white/20 active:scale-[0.95]"
                    @click="action.run()"
                >
                    <span class="flex size-9 items-center justify-center rounded-full bg-white/15">
                        <component :is="action.icon" class="size-[18px]" :stroke-width="2.2" />
                    </span>
                    <span class="text-small font-medium">{{ action.label }}</span>
                </button>
            </div>
        </div>
    </section>

    <!-- HP: yang perlu ditindak tampil paling dulu -->
    <DueRecurring v-if="!wide && isCurrentMonth && due.length" :items="due" class="mb-6" />

    <!-- Kartu akun yang bisa digeser (HP) -->
    <section class="mb-2 md:hidden">
        <div class="mb-1 flex items-baseline justify-between">
            <h2 class="section-title">Akun</h2>
            <Link :href="route('accounts.index')" class="text-[13px] font-medium text-accent-text">Kelola</Link>
        </div>
        <!-- Wadah geser memotong apa pun di luar batasnya (overflow), jadi beri ruang
             atas/bawah agar bayangan kartu tidak terpotong jadi garis lurus. -->
        <div class="no-scrollbar -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-3 overflow-x-auto px-4 pt-2 pb-6">
            <Link
                v-for="account in activeAccounts"
                :key="account.id"
                :href="route('transactions.index', { account: account.id })"
                class="relative isolate flex w-[46%] min-w-[156px] shrink-0 snap-start flex-col justify-between gap-4 overflow-hidden rounded-[20px] border border-line p-3.5 shadow-[0_6px_14px_-10px_rgb(0_0_0/0.22)] transition active:scale-[0.97]"
                :style="{ background: accountBg(account.color) }"
            >
                <span class="absolute -top-10 -right-10 -z-10 size-28 rounded-full" :style="{ background: tint(account.color, 16) }" aria-hidden="true" />
                <span class="flex items-center justify-between">
                    <span class="grid size-9 place-items-center rounded-full bg-surface/85 shadow-card">
                        <component :is="accountIcon(account.type)" class="size-[18px]" :style="{ color: color(account.color) }" :stroke-width="2" />
                    </span>
                    <span class="text-2xs font-semibold tracking-wider text-ink-2/75 uppercase">{{ ACCOUNT_TYPES[account.type]?.label }}</span>
                </span>
                <span class="min-w-0">
                    <span class="block truncate text-[13px] text-ink-2">{{ account.name }}</span>
                    <Money
                        :value="account.balance"
                        animate
                        class="mt-0.5 block truncate text-[18px] font-semibold tracking-[-0.02em]"
                        :class="account.balance < 0 && 'text-neg'"
                    />
                </span>
            </Link>
            <Link
                :href="route('accounts.index')"
                class="flex w-[28%] min-w-[104px] shrink-0 snap-start flex-col items-center justify-center gap-2 rounded-[20px] border border-dashed border-line-strong text-[13px] text-muted transition active:scale-[0.97]"
            >
                <Plus class="size-5" />
                Akun
            </Link>
        </div>
    </section>

    <div class="grid gap-x-8 gap-y-6 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="flex min-w-0 flex-col gap-6">
            <DueRecurring v-if="wide && isCurrentMonth && due.length" :items="due" />

            <!-- Urutan di HP (max-md:order-*): hari ini, anggaran, transaksi terakhir, baru ringkasan bulan. -->
            <!-- Arus kas bulan ini -->
            <section class="card p-4 max-md:order-4 md:p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="section-title">Arus kas</h2>
                    <MonthSwitcher :month="month" class="-mr-2" @change="changeMonth" />
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="mb-2 flex items-center gap-2 text-[13px] text-muted">
                            <span class="grid size-6 place-items-center rounded-full bg-pos/12 text-pos">
                                <ArrowDownLeft class="size-3.5" :stroke-width="2.4" />
                            </span>
                            Masuk
                        </p>
                        <p class="text-[21px] font-semibold tracking-tight md:text-[24px]">
                            <Money :value="totals.income" animate />
                        </p>
                        <p v-if="incomeDelta !== null" class="mt-1 flex items-center gap-1 text-small text-muted">
                            <component :is="incomeDelta >= 0 ? ArrowUpRight : ArrowDownRight" class="size-3.5" />
                            {{ Math.abs(incomeDelta) }}% vs {{ prevLabel }}
                        </p>
                    </div>
                    <div>
                        <p class="mb-2 flex items-center gap-2 text-[13px] text-muted">
                            <span class="grid size-6 place-items-center rounded-full bg-neg/12 text-neg">
                                <ArrowUpRight class="size-3.5" :stroke-width="2.4" />
                            </span>
                            Keluar
                        </p>
                        <p class="text-[21px] font-semibold tracking-tight md:text-[24px]">
                            <Money :value="totals.expense" animate />
                        </p>
                        <p
                            v-if="expenseDelta !== null"
                            class="mt-1 flex items-center gap-1 text-small"
                            :class="expenseDelta > 0 ? 'text-neg' : 'text-pos'"
                        >
                            <component :is="expenseDelta >= 0 ? ArrowUpRight : ArrowDownRight" class="size-3.5" />
                            {{ Math.abs(expenseDelta) }}% vs {{ prevLabel }}
                        </p>
                    </div>
                </div>

                <div class="mt-5">
                    <div class="h-2 overflow-hidden rounded-full bg-sunken" role="presentation">
                        <div
                            class="h-full rounded-full transition-[width] duration-700 ease-out-soft"
                            :style="{
                                width: `${Math.min(100, (spentRatio ?? (totals.expense ? 1 : 0)) * 100)}%`,
                                background: spentRatio !== null && spentRatio <= 1 ? 'var(--bar)' : 'var(--neg)',
                            }"
                        />
                    </div>
                    <p class="mt-2 flex items-center justify-between gap-3 text-small text-muted">
                        <span>{{ ratioText }}</span>
                        <span class="whitespace-nowrap">
                            Selisih <Money :value="net" sign class="font-medium" :class="net >= 0 ? 'text-pos' : 'text-neg'" />
                        </span>
                    </p>
                </div>
            </section>

            <!-- Wawasan hari ini -->
            <div v-if="todayStat" class="flex items-center gap-3 rounded-2xl max-md:order-1 max-md:-mb-2 md:-mt-2 border border-accent/10 bg-accent-soft/70 px-4 py-3">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-surface text-accent-text shadow-card">
                    <Sun class="size-4" :stroke-width="2" />
                </span>
                <p class="text-[13px] leading-snug text-ink-2">
                    <template v-if="todayStat.spent">
                        Hari ini keluar <Money :value="todayStat.spent" class="font-semibold text-ink" />
                        <template v-if="todayStat.diff !== null">
                            ·
                            <span class="whitespace-nowrap" :class="todayStat.diff > 0 ? 'text-neg' : 'text-pos'">
                                {{ Math.abs(todayStat.diff) }}% {{ todayStat.diff > 0 ? 'di atas' : 'di bawah' }} rata-rata
                            </span>
                        </template>
                    </template>
                    <template v-else>Belum ada pengeluaran hari ini. Pertahankan!</template>
                </p>
            </div>

            <!-- Anggaran: nominalnya tetap tampil walau mode privasi aktif (permintaan pemilik) -->
            <section v-if="budget" class="card p-4 max-md:order-2 md:p-5">
                <div class="mb-3 flex items-baseline justify-between">
                    <h2 class="section-title">Anggaran</h2>
                    <Link :href="route('categories.index')" class="text-[13px] text-accent-text hover:underline">Atur</Link>
                </div>
                <template v-if="budget.left > 0">
                    <p class="text-[13px] text-muted">Jatah harian</p>
                    <p class="mt-0.5 text-[24px] font-semibold tracking-tight">
                        <Money :value="budget.perDay" reveal animate /><span class="text-[15px] font-medium text-muted"> /hari</span>
                    </p>
                    <p class="mt-1 text-small text-muted">
                        Sisa <Money :value="budget.left" reveal class="font-medium text-ink-2" /> untuk {{ budget.daysLeft }} hari lagi
                    </p>
                </template>
                <template v-else>
                    <p class="text-[13px] text-muted">Anggaran terlampaui</p>
                    <p class="mt-0.5 text-[24px] font-semibold tracking-tight text-neg"><Money :value="-budget.left" reveal /></p>
                    <p class="mt-1 text-small text-muted">di atas total anggaran {{ period.thisLabel.value }}</p>
                </template>
                <div class="mt-4 h-2 overflow-hidden rounded-full bg-sunken" role="presentation">
                    <div
                        class="h-full rounded-full transition-[width] duration-700 ease-out-soft"
                        :class="budget.ratio > 1 ? 'bg-neg' : budget.ratio >= 0.85 ? 'bg-warn' : 'bg-bar'"
                        :style="{ width: `${Math.min(100, budget.ratio * 100)}%` }"
                    />
                </div>
                <p class="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-small text-muted">
                    <span>Terpakai <Money :value="budget.spent" reveal /> dari <Money :value="budget.total" reveal /></span>
                    <span v-if="budget.overCount" class="rounded-full bg-neg/10 px-2 py-0.5 font-medium whitespace-nowrap text-neg">
                        {{ budget.overCount }} kategori lewat
                    </span>
                </p>
                <p v-if="budget.separate" class="mt-3 flex items-center gap-2 border-t border-line pt-3 text-small text-muted">
                    <ReceiptText class="size-3.5 shrink-0" :stroke-width="2.2" />
                    <span>Alokasi terpisah <Money :value="budget.separate" reveal class="font-medium text-ink-2" /> · di luar jatah harian</span>
                </p>
                <p v-if="budget.urgent" class="mt-3 flex items-center gap-2 border-t border-line pt-3 text-small text-muted">
                    <Siren class="size-3.5 shrink-0 text-neg" :stroke-width="2.2" />
                    <span>Darurat <Money :value="budget.urgent" reveal class="font-medium text-ink-2" /> · di luar anggaran</span>
                </p>
            </section>

            <div class="card p-4 max-md:order-5 md:p-5">
                <DailyChart :month="month" :daily="daily" />
            </div>

            <!-- Terakhir -->
            <section class="max-md:order-3">
                <div class="mb-2 flex items-baseline justify-between">
                    <h2 class="section-title">Terakhir</h2>
                    <Link
                        :href="route('transactions.index', isCurrentMonth ? {} : { month })"
                        class="text-[13px] text-accent-text hover:underline"
                    >
                        Lihat semua
                    </Link>
                </div>
                <TransactionGroups v-if="recent.length" :transactions="recent" :sticky="false" />
                <div v-else class="card px-4 py-10 text-center">
                    <span class="mx-auto mb-3 grid size-12 place-items-center rounded-full bg-accent-soft text-accent-text">
                        <Plus class="size-5" />
                    </span>
                    <p class="mb-4 text-sm text-muted">Belum ada catatan di {{ period.thisLabel.value }}.</p>
                    <button type="button" class="btn btn-quiet" @click="openQuickAdd()">Catat transaksi pertama</button>
                </div>
            </section>
        </div>

        <aside class="flex min-w-0 flex-col gap-6">
            <CategoryBreakdown class="card p-4 md:p-5" :month="month" :items="byCategory" :limit="5" />

            <section class="card hidden p-5 md:block">
                <div class="mb-3 flex items-baseline justify-between">
                    <h2 class="section-title">Akun</h2>
                    <Link :href="route('accounts.index')" class="text-[13px] text-accent-text hover:underline">Kelola</Link>
                </div>
                <ul class="-mx-2">
                    <li v-for="account in activeAccounts" :key="account.id">
                        <Link
                            :href="route('transactions.index', { account: account.id })"
                            class="flex items-center gap-3 rounded-xl px-2 py-2 transition-colors hover:bg-sunken/70"
                        >
                            <IconTile :icon="accountIcon(account.type)" :color="account.color" size="sm" />
                            <span class="flex-1 truncate text-[14px]">{{ account.name }}</span>
                            <Money :value="account.balance" class="text-[14px] font-medium tnum" :class="account.balance < 0 && 'text-neg'" />
                        </Link>
                    </li>
                </ul>
            </section>
        </aside>
    </div>
</template>

<style scoped>
.minibar-enter-active,
.minibar-leave-active {
    transition:
        transform 0.3s var(--ease-sheet),
        opacity 0.2s ease;
}
.minibar-enter-from,
.minibar-leave-to {
    transform: translateY(-100%);
    opacity: 0;
}
</style>
