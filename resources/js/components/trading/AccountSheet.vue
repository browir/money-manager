<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';
import Sheet from '@/components/ui/Sheet.vue';
import UsdField from '@/components/ui/UsdField.vue';

const isOpen = ref(false);
const editing = ref(null);
const confirmDelete = ref(false);
const form = useForm({ name: '', start_balance: null, balance: null, target_percent: '' });

function open(account = null) {
    editing.value = account;
    confirmDelete.value = false;
    form.clearErrors();
    form.name = account?.name ?? '';
    form.start_balance = account?.start_balance ?? null;
    form.balance = account?.balance ?? null;
    form.target_percent = account?.target_percent != null ? String(account.target_percent).replace('.', ',') : '';
    isOpen.value = true;
}
defineExpose({ open });

const done = { preserveScroll: true, preserveState: true, onSuccess: () => (isOpen.value = false) };
function save() {
    const f = form.transform((d) => ({
        ...d,
        balance: d.balance ?? d.start_balance, // akun baru: kosong = sama dengan balance awal
        target_percent: String(d.target_percent).trim().replace(',', '.') || null,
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
            <div>
                <label for="ta-target" class="field-label">Target profit (%)</label>
                <input id="ta-target" v-model="form.target_percent" class="field" inputmode="decimal" maxlength="6" placeholder="Misal: 12 (boleh kosong)" />
                <p v-if="form.errors.target_percent" class="field-error">{{ form.errors.target_percent }}</p>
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
