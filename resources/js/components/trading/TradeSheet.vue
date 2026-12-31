<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { CalendarDays, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';
import CalendarPicker from '@/components/ui/CalendarPicker.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Sheet from '@/components/ui/Sheet.vue';
import Usd from '@/components/ui/Usd.vue';
import UsdField from '@/components/ui/UsdField.vue';
import { dayLabel, today } from '@/lib/dates';

const props = defineProps({
    accounts: { type: Array, required: true },
    trades: { type: Array, required: true },
});
const SIDES = [
    { value: 'buy', label: 'Buy' },
    { value: 'sell', label: 'Sell' },
];
const isOpen = ref(false);
const editing = ref(null);
const confirmDelete = ref(false);
const showCalendar = ref(false);
const result = ref('profit'); // profit | loss
const amount = ref(null); // sen, selalu positif
const form = useForm({ trading_account_id: null, side: 'buy', pnl: 0, pair: '', reason: '', evaluation: '', traded_on: today() });

const adjustment = computed(() => editing.value && !editing.value.side);
// Hanya dua pair yang ditradingkan; catatan lama dengan pair lain tetap bisa dibuka apa adanya.
const PAIRS = ['NASDAQ', 'XAUUSD'];
const pairOptions = computed(() => {
    const old = editing.value?.pair;
    return (old && !PAIRS.includes(old) ? [...PAIRS, old] : PAIRS).map((value) => ({ value, label: value }));
});

function open({ trade = null, accountId = null, day = null } = {}) {
    editing.value = trade;
    confirmDelete.value = false;
    showCalendar.value = false;
    form.clearErrors();
    const last = props.trades.find((t) => t.side);
    form.trading_account_id = trade?.account_id ?? accountId ?? props.accounts[0]?.id;
    form.side = trade?.side ?? last?.side ?? 'buy';
    form.pair = trade?.pair ?? (PAIRS.includes(last?.pair) ? last.pair : PAIRS[1]);
    form.reason = trade?.reason ?? '';
    form.evaluation = trade?.evaluation ?? '';
    form.traded_on = trade?.traded_on ?? day ?? today();
    result.value = trade && trade.pnl < 0 ? 'loss' : 'profit';
    amount.value = trade ? Math.abs(trade.pnl) : null;
    isOpen.value = true;
}
defineExpose({ open });

const done = { preserveScroll: true, preserveState: true, onSuccess: () => (isOpen.value = false) };
function save() {
    if (amount.value == null || form.processing) return;
    if (result.value === 'loss' && amount.value > 0 && !form.evaluation.trim()) {
        form.setError('evaluation', 'Loss perlu evaluasi, singkat saja.');
        document.getElementById('trade-evaluation')?.focus();
        return;
    }
    form.pnl = result.value === 'loss' ? -amount.value : amount.value;
    navigator.vibrate?.(8);
    if (editing.value) form.put(route('trading.trades.update', editing.value.id), done);
    else form.post(route('trading.trades.store'), done);
}
function destroy() {
    if (!confirmDelete.value) return void (confirmDelete.value = true);
    router.delete(route('trading.trades.destroy', editing.value.id), done);
}
</script>

<template>
    <Sheet :open="isOpen" :title="adjustment ? 'Penyesuaian saldo' : editing ? 'Ubah trade' : 'Catat trade'" @close="isOpen = false">
        <p v-if="adjustment" class="pb-4 text-[15px] text-ink-2">
            Saldo disesuaikan <Usd :value="editing.pnl" sign class="font-semibold text-ink" />, {{ dayLabel(editing.traded_on) }}. Hapus untuk membatalkannya.
        </p>

        <form v-else id="trade-form" class="flex flex-col gap-4 pb-2" @submit.prevent="save">
            <div class="grid grid-cols-2 gap-2">
                <Segmented v-model="form.side" :options="SIDES" aria-label="Arah" />
                <div class="grid h-10 grid-cols-2 gap-1 rounded-xl bg-sunken p-1" role="radiogroup" aria-label="Hasil">
                    <button
                        v-for="r in ['profit', 'loss']"
                        :key="r"
                        type="button"
                        role="radio"
                        :aria-checked="result === r"
                        class="rounded-[9px] text-[13px] font-medium capitalize transition-colors"
                        :class="result !== r ? 'text-muted' : r === 'profit' ? 'bg-pos text-surface' : 'bg-neg text-surface'"
                        @click="result = r"
                    >
                        {{ r }}
                    </button>
                </div>
            </div>

            <div>
                <label for="trade-amount" class="field-label">{{ result === 'loss' ? 'Loss berapa?' : 'Profit berapa?' }}</label>
                <UsdField id="trade-amount" v-model="amount" large data-autofocus />
                <p v-if="form.errors.pnl" class="field-error">{{ form.errors.pnl }}</p>
            </div>

            <div>
                <label for="trade-reason" class="field-label">Alasan entry</label>
                <textarea id="trade-reason" v-model="form.reason" rows="2" maxlength="500" class="field h-auto resize-none py-2.5 leading-snug" placeholder="Misal: retest support, tren naik" />
                <p v-if="form.errors.reason" class="field-error">{{ form.errors.reason }}</p>
            </div>

            <div>
                <label for="trade-evaluation" class="field-label">
                    Evaluasi <span class="font-normal text-muted">({{ result === 'loss' ? 'wajib' : 'opsional' }})</span>
                </label>
                <textarea
                    id="trade-evaluation"
                    v-model="form.evaluation"
                    rows="2"
                    maxlength="500"
                    class="field h-auto resize-none py-2.5 leading-snug"
                    :placeholder="result === 'loss' ? 'Apa yang bisa diperbaiki?' : 'Apa yang perlu diulangi?'"
                    @input="form.clearErrors('evaluation')"
                />
                <p v-if="form.errors.evaluation" class="field-error">{{ form.errors.evaluation }}</p>
            </div>

            <div class="flex gap-2">
                <button
                    type="button"
                    class="inline-flex h-11 shrink-0 items-center gap-2 rounded-xl border border-line px-3 text-sm font-medium whitespace-nowrap text-ink-2"
                    :aria-expanded="showCalendar"
                    @click="showCalendar = !showCalendar"
                >
                    <CalendarDays class="size-4" /> {{ dayLabel(form.traded_on) }}
                </button>
<Segmented v-model="form.pair" :options="pairOptions" class="h-11! min-w-0 flex-1" aria-label="Pair" />
            </div>
            <CalendarPicker v-if="showCalendar" v-model="form.traded_on" @picked="showCalendar = false" />
            <p v-if="form.errors.traded_on" class="field-error">{{ form.errors.traded_on }}</p>
            <div v-if="accounts.length > 1" class="no-scrollbar -mx-5 flex gap-2 overflow-x-auto px-5">
                <button v-for="a in accounts" :key="a.id" type="button" class="chip" :aria-pressed="form.trading_account_id === a.id" @click="form.trading_account_id = a.id">
                    {{ a.name }}
                </button>
            </div>
            <p v-if="form.errors.trading_account_id" class="field-error">{{ form.errors.trading_account_id }}</p>
        </form>

        <template #footer>
            <div class="flex items-center gap-2">
                <button v-if="editing" type="button" class="btn btn-danger h-12" :class="confirmDelete ? 'bg-neg text-white hover:bg-neg' : 'px-3'" aria-label="Hapus" @click="destroy">
                    <Trash2 class="size-4" /><span v-if="confirmDelete">Yakin hapus?</span>
                </button>
                <button v-if="!adjustment" type="submit" form="trade-form" class="btn btn-primary h-12 flex-1" :disabled="amount == null || form.processing">Simpan</button>
            </div>
        </template>
    </Sheet>
</template>
