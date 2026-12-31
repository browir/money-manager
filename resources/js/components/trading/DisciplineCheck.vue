<script setup>
import { router } from '@inertiajs/vue3';
import { Check, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';
import { dayLabel } from '@/lib/dates';

/** Pertanyaan "disiplin?" untuk satu hari. Ketuk jawaban yang sama lagi = hapus tanda. */
const props = defineProps({
    days: { type: Object, required: true },
    day: { type: String, required: true },
});
const answer = computed(() => props.days[props.day]);
const busy = ref(false);
function mark(value) {
    navigator.vibrate?.(8);
    router.put(
        route('trading.discipline'),
        { day: props.day, disciplined: answer.value === value ? null : value },
        { preserveScroll: true, preserveState: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) },
    );
}
</script>

<template>
    <div>
        <p class="mb-2.5 text-[15px] font-medium">{{ dayLabel(day) }} disiplin?</p>
        <div class="grid grid-cols-2 gap-2">
            <button
                type="button"
                class="btn h-12 border"
                :class="answer === true ? 'border-transparent bg-pos text-surface' : 'border-line bg-surface text-ink'"
                :aria-pressed="answer === true"
                :disabled="busy"
                @click="mark(true)"
            >
                <Check class="size-4" :stroke-width="2.4" /> Ya, disiplin
            </button>
            <button
                type="button"
                class="btn h-12 border"
                :class="answer === false ? 'border-transparent bg-neg text-surface' : 'border-line bg-surface text-ink-2'"
                :aria-pressed="answer === false"
                :disabled="busy"
                @click="mark(false)"
            >
                <X class="size-4" :stroke-width="2.4" /> Tidak
            </button>
        </div>
    </div>
</template>
