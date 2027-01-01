<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import { ArrowRight, ArrowRightLeft, CalendarDays, Check, Copy, LayoutGrid, Mic, Repeat, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { route } from 'ziggy-js';
import Keypad from '@/components/Keypad.vue';
import CalendarPicker from '@/components/ui/CalendarPicker.vue';
import Money from '@/components/ui/Money.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Sheet from '@/components/ui/Sheet.vue';
import { alertBudgets, snapshotBudgets } from '@/composables/useBudgetAlert';
import { celebrate } from '@/composables/useCelebration';
import { enqueue, newClientId } from '@/composables/useOutbox';
import { pushToast } from '@/composables/useToast';
import { closeQuickAdd, openQuickAdd, useQuickAdd } from '@/composables/useQuickAdd';
import { openVoice } from '@/composables/useVoice';
import { useLedger } from '@/composables/useLedger';
import { addDays, dayLabel, today } from '@/lib/dates';
import { usePeriod } from '@/composables/usePeriod';
import { accountIcon, categoryIcon } from '@/lib/icons';
import { digits, evaluate, formatExpr, hasOperator, pressKey } from '@/lib/money';
import { color, tint } from '@/lib/palette';

const state = useQuickAdd();
const page = usePage();
const { activeAccounts, categories, accountById, categoryById, noteSuggestions } = useLedger();

const TYPES = [
    { value: 'expense', label: 'Pengeluaran' },
    { value: 'income', label: 'Pemasukan' },
    { value: 'transfer', label: 'Transfer' },
];

const form = useForm({
    type: 'expense',
    account_id: null,
    to_account_id: null,
    category_id: null,
    note: '',
    occurred_on: today(),
    recurring_id: null, // diisi saat mencatat dari jadwal berulang (jadwal ikut maju)
    client_id: null, // UUID per transaksi baru: aman dikirim ulang dari antrean offline
});
const expr = ref('');
const amount = computed(() => evaluate(expr.value));
const editing = computed(() => state.transaction);
const shake = ref(false);
const amountFocused = ref(false);
const showCalendar = ref(false);
const calendarEl = ref(null);

// Kalender bisa muncul di bawah lipatan sheet (di atas keypad): gulir agar terlihat.
watch(showCalendar, async (open) => {
    if (!open) return;
    await new Promise((r) => setTimeout(r, 320));
    calendarEl.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
});

// Yang paling sering dipakai (90 hari) di depan; sisanya ikut urutan manual (sort stabil).
// Kategori darurat selalu di ujung agar tidak terpilih tanpa sengaja.
const typeCategories = computed(() =>
    categories.value
        .filter((c) => c.type === (form.type === 'income' ? 'income' : 'expense'))
        .sort((a, b) => a.urgent - b.urgent || (b.uses ?? 0) - (a.uses ?? 0)),
);

/* Layar sentuh: dua baris kategori tersering saja, sisanya dibuka lewat "Semua",
   supaya tanggal & catatan tetap terlihat di atas keypad. */
const touch = useMediaQuery('(pointer: coarse)');
const COLLAPSED = 8; // 2 baris x 4 kolom, termasuk tombol "Semua"
const showAllCategories = ref(false);
const canCollapse = computed(() => touch.value && typeCategories.value.length > COLLAPSED);
const visibleCategories = computed(() => {
    if (!canCollapse.value || showAllCategories.value) return typeCategories.value;
    const top = typeCategories.value.slice(0, COLLAPSED - 1);
    const picked = categoryById.value[form.category_id];
    // Pilihan di luar yang teratas tetap terlihat.
    return picked && !top.includes(picked) && typeCategories.value.includes(picked) ? [...top.slice(0, -1), picked] : top;
});

function pickCategory(id) {
    form.category_id = form.category_id === id ? null : id;
    showAllCategories.value = false;
}

/* ---- Catat lagi: transaksi yang berulang kali dicatat, sekali ketuk terisi semua ---- */
const repeats = computed(() => {
    if (editing.value || form.type === 'transfer' || form.note || form.category_id || expr.value) return [];
    return noteSuggestions.value.filter((s) => s.type === form.type && s.uses > 1 && s.amount > 0).slice(0, 6);
});

function repeat(s) {
    navigator.vibrate?.(4);
    form.note = s.note;
    form.category_id = categoryById.value[s.category_id] ? s.category_id : null;
    if (activeAccounts.value.some((a) => a.id === s.account_id)) form.account_id = s.account_id;
    expr.value = String(s.amount);
    showAllCategories.value = false;
    form.clearErrors();
}

/* Saat menulis catatan, keyboard HP sudah memakan setengah layar: sembunyikan keypad angka. */
const noteFocused = ref(false);
const selectedAccount = computed(() => accountById.value[form.account_id]);

/* ---- Saran catatan dari riwayat ---- */
const suggestions = computed(() => {
    if (form.type === 'transfer') return [];
    const typed = form.note.trim().toLowerCase();
    let pool = noteSuggestions.value.filter((s) => s.type === form.type);
    if (typed) pool = pool.filter((s) => s.note.toLowerCase().includes(typed) && s.note.toLowerCase() !== typed);
    else if (form.category_id) pool = pool.filter((s) => s.category_id === form.category_id);
    else return [];
    const seen = new Set();
    return pool.filter((s) => !seen.has(s.note.toLowerCase()) && seen.add(s.note.toLowerCase())).slice(0, 6);
});

function pickSuggestion(s) {
    form.note = s.note;
    if (!form.category_id && categoryById.value[s.category_id]) form.category_id = s.category_id;
}

/* ---- Sisa anggaran kategori (hanya periode berjalan; "spent" dari server) ---- */
const period = usePeriod();
const inCurrentPeriod = (iso) => period.of(iso) === period.current.value;
const budgetHint = computed(() => {
    const c = categoryById.value[form.category_id];
    if (form.type === 'expense' && c?.urgent) return { urgent: true };
    if (form.type !== 'expense' || !c?.budget || !inCurrentPeriod(form.occurred_on)) return null;
    const e = editing.value;
    const already = e && e.type === 'expense' && e.category_id === c.id && inCurrentPeriod(e.occurred_on) ? e.amount : 0;
    const left = c.budget - (c.spent - already) - amount.value;
    return { name: c.name, separate: !c.daily, left, over: left < 0 };
});
const targetAccounts = computed(() => activeAccounts.value.filter((a) => a.id !== form.account_id));

function remembered(key) {
    try {
        return JSON.parse(localStorage.getItem('sisih:last') || '{}')[key];
    } catch {
        return undefined;
    }
}
function remember(values) {
    try {
        localStorage.setItem('sisih:last', JSON.stringify({ ...JSON.parse(localStorage.getItem('sisih:last') || '{}'), ...values }));
    } catch {
        // abaikan
    }
}

function reset() {
    const t = state.transaction;
    form.clearErrors();
    showCalendar.value = false;
    showAllCategories.value = false;
    noteFocused.value = false;
    if (t) {
        form.type = t.type;
        form.account_id = t.account_id;
        form.to_account_id = t.to_account_id;
        form.category_id = t.category_id;
        form.note = t.note ?? '';
        form.occurred_on = t.occurred_on;
        form.recurring_id = null;
        form.client_id = null;
        expr.value = String(t.amount);
        return;
    }
    const ids = activeAccounts.value.map((a) => a.id);
    // Duplikat: salin isian transaksi asal, tapi tanggalnya hari ini.
    const tpl = state.template;
    const lastAccount = tpl?.account_id ?? remembered('account');
    form.type = state.type;
    form.account_id = ids.includes(lastAccount) ? lastAccount : (ids[0] ?? null);
    form.to_account_id = tpl?.to_account_id ?? null;
    form.category_id = tpl?.category_id ?? null;
    form.note = tpl?.note ?? '';
    // Jadwal berulang & draf suara membawa tanggalnya sendiri; duplikat memakai hari ini.
    form.occurred_on = tpl?.occurred_on && (tpl.recurring_id || tpl.fromVoice) ? tpl.occurred_on : today();
    form.recurring_id = tpl?.recurring_id ?? null;
    form.client_id = newClientId();
    expr.value = tpl?.amount ? String(tpl.amount) : '';
    if (form.type === 'transfer' && !form.to_account_id) form.to_account_id = targetAccounts.value[0]?.id ?? null;
}

watch(
    () => state.nonce,
    () => state.open && reset(),
);

function duplicate() {
    openQuickAdd({ template: editing.value });
}

function makeRecurring() {
    const id = editing.value.id;
    closeQuickAdd();
    router.visit(route('recurring.index', { dari: id }));
}

// Ganti tipe: kategori lama tidak lagi relevan.
watch(
    () => form.type,
    (type, old) => {
        const source = editing.value ?? state.template;
        if (old && type !== old && !(source && source.type === type)) form.category_id = null;
        if (type === 'transfer' && !form.to_account_id) form.to_account_id = targetAccounts.value[0]?.id ?? null;
    },
);
watch(
    () => form.account_id,
    (id) => {
        if (form.to_account_id === id) form.to_account_id = targetAccounts.value[0]?.id ?? null;
    },
);

function press(key) {
    expr.value = pressKey(expr.value, key);
    form.clearErrors('amount');
}

function onAmountKey(e) {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    const map = { Backspace: 'back', Delete: 'clear', '+': '+', '-': '-', k: '000', K: '000' };
    const key = /^\d$/.test(e.key) ? e.key : map[e.key];
    if (key) {
        e.preventDefault();
        press(key);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        submit();
    }
}

function submit() {
    if (amount.value <= 0) {
        shake.value = true;
        navigator.vibrate?.([20, 40, 20]);
        setTimeout(() => (shake.value = false), 400);
        return;
    }

    // Rekam detail sekarang: form direset begitu sheet ditutup.
    const summary = describe();
    const budgetsBefore = snapshotBudgets(categories.value);

    // Offline: transaksi baru masuk antrean di HP; perubahan belum bisa disimpan.
    if (!navigator.onLine) {
        editing.value ? offlineEditBlocked() : queueOffline(summary);
        return;
    }

    const options = {
        preserveScroll: true,
        onSuccess: (p) => {
            remember({ account: form.account_id });
            closeQuickAdd();
            celebrate(summary);
            alertBudgets(budgetsBefore, p.props.categories);
        },
        // Koneksi putus di tengah jalan: antre (client_id mencegah dobel bila ternyata sudah sampai).
        onNetworkError: () => {
            editing.value ? offlineEditBlocked() : queueOffline(summary);
            return false;
        },
    };
    const payload = form.transform((data) => ({ ...data, amount: amount.value }));

    if (editing.value) {
        payload.put(route('transactions.update', editing.value.id), options);
    } else {
        payload.post(route('transactions.store'), options);
    }
}

function queueOffline(summary) {
    enqueue(
        { ...form.data(), amount: amount.value },
        { title: form.note || summary.subtitle, amount: amount.value, type: form.type },
    );
    remember({ account: form.account_id });
    closeQuickAdd();
    celebrate({ ...summary, label: 'Tersimpan di HP', subtitle: 'Dikirim otomatis saat online' });
}

function offlineEditBlocked() {
    shake.value = true;
    setTimeout(() => (shake.value = false), 400);
    pushToast({ message: 'Sedang offline: perubahan belum bisa disimpan' });
}

const LABELS = { expense: 'Pengeluaran tercatat', income: 'Pemasukan tercatat', transfer: 'Transfer tercatat' };

function describe() {
    const from = accountById.value[form.account_id]?.name;
    if (form.type === 'transfer') {
        return {
            type: 'transfer',
            amount: amount.value,
            label: editing.value ? 'Perubahan tersimpan' : LABELS.transfer,
            subtitle: `${from} → ${accountById.value[form.to_account_id]?.name ?? '?'}`,
            icon: ArrowRightLeft,
            color: 'slate',
        };
    }
    const category = categoryById.value[form.category_id];
    return {
        type: form.type,
        amount: amount.value,
        label: editing.value ? 'Perubahan tersimpan' : LABELS[form.type],
        subtitle: [category?.name ?? 'Tanpa kategori', from].filter(Boolean).join(' · '),
        icon: categoryIcon(category?.icon),
        color: category?.color ?? 'slate',
    };
}

function destroy() {
    router.delete(route('transactions.destroy', editing.value.id), {
        preserveScroll: true,
        onSuccess: () => closeQuickAdd(),
    });
}

function setDate(iso) {
    form.occurred_on = iso;
    showCalendar.value = false;
}

const quickDates = computed(() => [0, -1, -2].map((n) => addDays(today(), n)));
const amountTone = computed(() => ({ income: 'text-pos', transfer: 'text-ink-2' })[form.type] ?? 'text-ink');
</script>

<template>
    <Sheet :open="state.open" :title="editing ? 'Ubah transaksi' : 'Catat transaksi'" @close="closeQuickAdd">
        <template #header>
            <div class="flex w-full items-center gap-2">
                <Segmented v-model="form.type" :options="TYPES" class="flex-1" />
                <button
                    v-if="!editing && page.props.features?.voice"
                    type="button"
                    class="icon-btn -mr-1 text-accent-text"
                    aria-label="Panggil LAX"
                    title="Panggil LAX"
                    @click="closeQuickAdd(), openVoice()"
                >
                    <Mic class="size-[18px]" />
                </button>
                <button
                    v-if="editing"
                    type="button"
                    class="icon-btn"
                    aria-label="Jadikan berulang"
                    title="Jadikan transaksi berulang"
                    @click="makeRecurring"
                >
                    <Repeat class="size-[18px]" />
                </button>
                <button
                    v-if="editing"
                    type="button"
                    class="icon-btn"
                    aria-label="Duplikat transaksi"
                    title="Duplikat sebagai transaksi baru"
                    @click="duplicate"
                >
                    <Copy class="size-[18px]" />
                </button>
                <button
                    v-if="editing"
                    type="button"
                    class="icon-btn text-neg hover:text-neg"
                    aria-label="Hapus transaksi"
                    title="Hapus"
                    @click="destroy"
                >
                    <Trash2 class="size-[18px]" />
                </button>
            </div>
        </template>

        <!-- Nominal -->
        <div
            data-autofocus
            tabindex="0"
            role="textbox"
            aria-label="Nominal"
            class="group relative -mx-2 mb-3 rounded-2xl px-2 pt-1 pb-1 outline-none pointer:mb-4 pointer:pt-3 pointer:pb-4"
            :class="shake && 'animate-[shake_0.36s]'"
            @keydown="onAmountKey"
            @focus="amountFocused = true"
            @blur="amountFocused = false"
        >
            <p class="h-5 truncate text-sm text-muted tnum">
                <span v-if="hasOperator(expr)">{{ formatExpr(expr) }} =</span>
                <span v-else-if="editing" class="text-muted">{{ dayLabel(editing.occurred_on) }}</span>
                <span v-else-if="selectedAccount">Saldo {{ selectedAccount.name }} <Money :value="selectedAccount.balance" /></span>
            </p>
            <p class="flex items-baseline gap-1.5 font-semibold tracking-[-0.03em]" :class="amountTone">
                <span class="text-xl font-medium text-muted">Rp</span>
                <span class="text-[44px] leading-none md:text-[48px]">{{ digits(amount) }}</span>
                <span
                    class="ml-0.5 h-9 w-[2px] self-center rounded-full bg-accent-text opacity-0"
                    :class="amountFocused && 'animate-[blink_1.1s_steps(1)_infinite] pointer:opacity-100'"
                />
            </p>
            <p v-if="form.errors.amount" class="field-error">{{ form.errors.amount }}</p>
            <p class="mt-2 hidden text-xs text-muted pointer:block">
                Ketik angka · <kbd class="font-mono">k</kbd> = 000 · <kbd class="font-mono">+</kbd>/<kbd class="font-mono">−</kbd> untuk hitung ·
                <kbd class="font-mono">Enter</kbd> simpan
            </p>
        </div>

        <!-- Catat lagi -->
        <section v-if="repeats.length" class="mb-3">
            <h3 class="eyebrow mb-1.5">Sering dicatat</h3>
            <div class="no-scrollbar -mx-5 flex gap-2 overflow-x-auto px-5">
                <button
                    v-for="s in repeats"
                    :key="s.note + s.category_id"
                    type="button"
                    class="flex min-h-11 shrink-0 items-center gap-2 rounded-2xl bg-accent-soft px-3 text-left transition active:scale-[0.97]"
                    @click="repeat(s)"
                >
                    <component
                        :is="categoryIcon(categoryById[s.category_id]?.icon)"
                        class="size-4 shrink-0"
                        :style="{ color: color(categoryById[s.category_id]?.color ?? 'slate') }"
                        :stroke-width="2"
                    />
                    <span class="max-w-32 truncate text-[13px] font-medium">{{ s.note }}</span>
                    <!-- Harga kebiasaan, bukan saldo: tetap tampil walau mode privasi aktif. -->
                    <Money :value="s.amount" compact reveal class="text-[13px] text-muted tnum" />
                </button>
            </div>
        </section>

        <!-- Akun -->
        <section class="mb-3 pointer:mb-5">
            <!-- HP: judul yang sudah jelas dari isinya disembunyikan agar catatan muat di atas keypad. -->
            <h3 class="eyebrow mb-2" :class="form.type !== 'transfer' && 'touch:sr-only'">{{ form.type === 'transfer' ? 'Dari akun' : 'Akun' }}</h3>
            <div class="no-scrollbar -mx-5 flex gap-2 overflow-x-auto px-5">
                <button
                    v-for="account in activeAccounts"
                    :key="account.id"
                    type="button"
                    class="chip"
                    :aria-pressed="form.account_id === account.id"
                    @click="form.account_id = account.id"
                >
                    <component :is="accountIcon(account.type)" class="size-4" :stroke-width="1.9" />
                    {{ account.name }}
                </button>
            </div>
            <p v-if="form.errors.account_id" class="field-error">{{ form.errors.account_id }}</p>
        </section>

        <section v-if="form.type === 'transfer'" class="mb-5">
            <h3 class="eyebrow mb-2 flex items-center gap-1.5">Ke akun <ArrowRight class="size-3" /></h3>
            <div class="no-scrollbar -mx-5 flex gap-2 overflow-x-auto px-5">
                <button
                    v-for="account in targetAccounts"
                    :key="account.id"
                    type="button"
                    class="chip"
                    :aria-pressed="form.to_account_id === account.id"
                    @click="form.to_account_id = account.id"
                >
                    <component :is="accountIcon(account.type)" class="size-4" :stroke-width="1.9" />
                    {{ account.name }}
                </button>
            </div>
            <p v-if="form.errors.to_account_id" class="field-error">{{ form.errors.to_account_id }}</p>
        </section>

        <!-- Kategori -->
        <section v-else class="mb-2 pointer:mb-5">
            <h3 class="eyebrow mb-2 touch:sr-only">Kategori</h3>
            <div class="-mx-1 grid grid-cols-4 gap-1">
                <button
                    v-for="category in visibleCategories"
                    :key="category.id"
                    type="button"
                    class="cat"
                    :aria-pressed="form.category_id === category.id"
                    :style="
                        form.category_id === category.id
                            ? { background: tint(category.color, 16), boxShadow: `inset 0 0 0 1.5px ${color(category.color)}`, color: 'var(--ink)' }
                            : undefined
                    "
                    @click="pickCategory(category.id)"
                >
                    <span class="cat-icon" :style="{ background: tint(category.color, 18), color: color(category.color) }">
                        <component :is="categoryIcon(category.icon)" class="size-[18px]" :stroke-width="2" />
                    </span>
                    <span class="line-clamp-2">{{ category.name }}</span>
                </button>
                <button v-if="canCollapse && !showAllCategories" type="button" class="cat" aria-expanded="false" @click="showAllCategories = true">
                    <span class="cat-icon bg-sunken text-ink-2"><LayoutGrid class="size-[18px]" :stroke-width="1.9" /></span>
                    <span>Semua</span>
                </button>
            </div>
            <p v-if="budgetHint" class="mt-2 text-small" :class="budgetHint.over ? 'text-neg' : 'text-muted'">
                <template v-if="budgetHint.urgent">Darurat: tidak mengurangi anggaran bulanan</template>
                <template v-else-if="budgetHint.over">Melebihi anggaran {{ budgetHint.name }} <Money :value="-budgetHint.left" reveal /></template>
                <template v-else>Sisa anggaran {{ budgetHint.name }}: <Money :value="budgetHint.left" reveal /></template>
                <template v-if="budgetHint.separate"> · di luar jatah harian</template>
            </p>
        </section>

        <!-- Tanggal & catatan: satu baris -->
        <section class="mb-3">
            <div class="flex gap-2">
                <button
                    type="button"
                    class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl border px-3 text-sm font-medium whitespace-nowrap transition-colors"
                    :class="showCalendar || form.occurred_on !== today() ? 'border-accent-text bg-accent-soft text-accent-text' : 'border-line text-ink-2'"
                    :aria-expanded="showCalendar"
                    :aria-label="`Tanggal: ${dayLabel(form.occurred_on)}`"
                    @click="showCalendar = !showCalendar"
                >
                    <CalendarDays class="size-4" :stroke-width="1.9" />
                    {{ dayLabel(form.occurred_on) }}
                </button>
                <input
                    v-model="form.note"
                    type="text"
                    maxlength="160"
                    class="field min-w-0 flex-1"
                    placeholder="Catatan"
                    aria-label="Catatan"
                    enterkeyhint="done"
                    @focus="noteFocused = true"
                    @blur="noteFocused = false"
                    @keydown.enter.prevent="submit"
                />
            </div>

            <Transition name="calendar">
                <div v-if="showCalendar" ref="calendarEl">
                    <div class="pt-3">
                        <div class="mb-2 flex gap-2">
                            <button
                                v-for="iso in quickDates"
                                :key="iso"
                                type="button"
                                class="chip"
                                :aria-pressed="form.occurred_on === iso"
                                @click="setDate(iso)"
                            >
                                {{ dayLabel(iso) }}
                            </button>
                        </div>
                        <CalendarPicker v-model="form.occurred_on" @picked="showCalendar = false" />
                    </div>
                </div>
            </Transition>

            <div v-if="suggestions.length" class="no-scrollbar -mx-5 mt-2 flex gap-1.5 overflow-x-auto px-5">
                <button
                    v-for="s in suggestions"
                    :key="s.note"
                    type="button"
                    class="min-h-9 shrink-0 rounded-full bg-sunken px-3 text-[13px] text-ink-2 transition active:scale-95"
                    @pointerdown.prevent
                    @click="pickSuggestion(s)"
                >
                    {{ s.note }}
                </button>
            </div>
            <p v-if="form.errors.occurred_on" class="field-error">{{ form.errors.occurred_on }}</p>
            <p v-if="form.errors.note" class="field-error">{{ form.errors.note }}</p>
        </section>

        <template #footer>
            <!-- Ditahan di pointerdown agar kolom catatan tidak kehilangan fokus (tata letak bergeser sebelum ketukan sampai). -->
            <button
                v-if="noteFocused"
                type="button"
                class="btn btn-primary h-12 w-full pointer:hidden"
                :disabled="amount <= 0 || form.processing"
                @pointerdown.prevent
                @click="submit"
            >
                <Check class="size-[18px]" :stroke-width="2.4" /> {{ editing ? 'Perbarui' : 'Simpan' }}
            </button>
            <Keypad
                v-else
                class="pointer:hidden"
                :can-submit="amount > 0"
                :processing="form.processing"
                :submit-label="editing ? 'Perbarui' : 'Simpan'"
                @press="press"
                @submit="submit"
            />
            <div class="hidden items-center justify-between gap-3 pointer:flex">
                <span class="text-xs text-muted"><kbd class="font-mono">Esc</kbd> tutup</span>
                <button type="button" class="btn btn-primary min-w-32" :disabled="form.processing" @click="submit">
                    {{ editing ? 'Perbarui' : 'Simpan' }}
                </button>
            </div>
        </template>
    </Sheet>
</template>

<style scoped>
@reference '../../css/app.css';

.cat {
    @apply flex min-w-0 flex-col items-center gap-1.5 rounded-2xl px-1 py-2 text-center text-tiny leading-tight text-ink-2 transition-[background-color,box-shadow,transform] duration-150 active:scale-95 pointer:hover:bg-sunken;
}
.cat-icon {
    @apply inline-flex size-9 items-center justify-center rounded-full;
}
</style>

<style>
@keyframes shake {
    20%,
    60% {
        transform: translateX(-6px);
    }
    40%,
    80% {
        transform: translateX(6px);
    }
}
.calendar-enter-active,
.calendar-leave-active {
    display: grid;
    transition:
        grid-template-rows 0.3s var(--ease-out-soft),
        opacity 0.2s ease;
}
.calendar-enter-active > *,
.calendar-leave-active > * {
    min-height: 0;
    overflow: hidden;
}
.calendar-enter-from,
.calendar-leave-to {
    grid-template-rows: 0fr;
    opacity: 0;
}
.calendar-enter-to,
.calendar-leave-from {
    grid-template-rows: 1fr;
}
@keyframes blink {
    50% {
        opacity: 0;
    }
}
</style>
