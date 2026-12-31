<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';
import Sheet from '@/components/ui/Sheet.vue';
import UsdField from '@/components/ui/UsdField.vue';
import { percentOf } from '@/lib/trading';
import { usd } from '@/lib/usd';

const LIMITS = [
    { key: 'target_percent', label: 'Target profit', edge: 'Sampai', sign: 1 },
    { key: 'max_drawdown_percent', label: 'Maks. drawdown', edge: 'Batas', sign: -1 },
];

const isOpen = ref(false);
const editing = ref(null);
const confirmDelete = ref(false);
const form = useForm({ name: '', start_balance: null, balance: null, target_percent: '', max_drawdown_percent: '' });

/** "12" / "12%" / "8,5" -> angka persen (null bila kosong). */
const percent = (text) => String(text ?? '').replace(/[%\s]/g, '').replace(',', '.') || null;
const amountOf = (key) => percentOf(form.start_balance, Number(percent(form[key])) || null);
const shown = (v) => (v != null ? String(v).replace('.', ',') : '');

function open(account = null) {
    editing.value = account;
    confirmDelete.value = false;
    form.clearErrors();
    form.name = account?.name ?? '';
    form.start_balance = account?.start_balance ?? null;
    form.balance = account?.balance ?? null;
    form.target_percent = shown(account?.target_percent);
    form.max_drawdown_percent = shown(account?.max_drawdown_percent);
    isOpen.value = true;
}
defineExpose({ open });

const done = { preserveScroll: true, preserveState: true, onSuccess: () => (isOpen.value = false) };
function save() {
    const f = form.transform((d) => ({
        ...d,
        balance: d.balance ?? d.start_balance, // akun baru: kosong = sama dengan balance awal
        target_percent: percent(d.target_percent),
        max_drawdown_percent: percent(d.max_drawdown_percent),
    }));
    if (editing.value) f.put(route('trading.accounts.update', editing.value.id), done);
    else f.post(route('trading.accounts.store'), done);
}
function destroy() {
    if (!confirmDelete.value) return void (confirmDelete.value = true);
    router.delete(route('trading.accounts.destroy', editing.value.id), done);
}
</script>

<template>
    <Sheet :open="isOpen" :title="editing ? 'Ubah akun trading' : 'Akun trading baru'" @close="isOpen = false">
        <form id="trading-account-form" class="flex flex-col gap-4 pb-2" @submit.prevent="save">
            <div>
                <label for="ta-name" class="field-label">Nama akun</label>
                <input id="ta-name" v-model="form.name" class="field" maxlength="60" placeholder="Misal: Funding Pips 50K" data-autofocus />
                <p v-if="form.errors.name" class="field-error">{{ form.errors.name }}</p>
            </div>
            <div>
                <label for="ta-start" class="field-label">Balance awal</label>
                <UsdField id="ta-start" v-model="form.start_balance" placeholder="50.000" />
                <p v-if="form.errors.start_balance" class="field-error">{{ form.errors.start_balance }}</p>
            </div>
            <div>
                <label for="ta-balance" class="field-label">Saldo sekarang</label>
                <UsdField id="ta-balance" v-model="form.balance" placeholder="Sama dengan balance awal" />
                <p v-if="form.errors.balance" class="field-error">{{ form.errors.balance }}</p>
                <p v-if="editing" class="mt-1.5 text-small text-muted">Kalau berbeda dengan broker, ubah di sini. Selisihnya dicatat sebagai penyesuaian.</p>
            </div>
            <!-- Cukup ketik persennya; nominalnya dihitung dari balance awal. -->
            <div class="grid grid-cols-2 gap-3">
                <div v-for="f in LIMITS" :key="f.key">
                    <label :for="'ta-' + f.key" class="field-label">{{ f.label }}</label>
                    <span class="flex h-11 items-center rounded-xl border border-line bg-surface px-3.5 focus-within:border-accent-text">
                        <input
                            :id="'ta-' + f.key"
                            v-model="form[f.key]"
                            class="min-w-0 flex-1 bg-transparent text-base tnum outline-none placeholder:text-muted/60"
                            inputmode="decimal"
                            maxlength="6"
                            autocomplete="off"
                            placeholder="12"
                            @blur="form[f.key] = form[f.key].replace(/[%\s]/g, '')"
                        />
                        <span class="text-muted">%</span>
                    </span>
                    <p v-if="form.errors[f.key]" class="field-error">{{ form.errors[f.key] }}</p>
                    <p v-else-if="amountOf(f.key)" class="mt-1.5 text-small text-muted">
                        = <span class="font-semibold text-ink">{{ usd(amountOf(f.key)) }}</span>
                        <span class="block">{{ f.edge }} {{ usd(form.start_balance + f.sign * amountOf(f.key)) }}</span>
                    </p>
                    <p v-else class="mt-1.5 text-small text-muted">Boleh kosong</p>
                </div>
            </div>
        </form>
        <template #footer>
            <div class="flex items-center gap-2">
                <button v-if="editing" type="button" class="btn btn-danger h-12" :class="confirmDelete ? 'bg-neg text-white hover:bg-neg' : 'px-3'" aria-label="Hapus akun" @click="destroy">
                    <Trash2 class="size-4" /><span v-if="confirmDelete">Yakin hapus?</span>
                </button>
                <button type="submit" form="trading-account-form" class="btn btn-primary h-12 flex-1" :disabled="!form.name || !form.start_balance || form.processing">Simpan</button>
            </div>
            <p v-if="confirmDelete" class="mt-2 text-small text-neg">Semua jurnal di akun ini ikut terhapus.</p>
        </template>
    </Sheet>
</template>
