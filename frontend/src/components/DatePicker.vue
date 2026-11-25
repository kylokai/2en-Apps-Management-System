<script setup>
import { computed, ref, watch } from 'vue';
import { formatDate, holidaySet, isHoliday, isWeekend, monthMatrix, parseISO, todayISO } from '../utils';

const props = defineProps({
    modelValue: { type: String, default: '' },
    holidays: { type: Array, default: () => [] },
    min: { type: String, default: '' },
    placeholder: { type: String, default: 'Select date' },
});

const emit = defineEmits(['update:modelValue']);

const open = ref(false);
const initial = parseISO(props.modelValue || todayISO()) || new Date();
const viewYear = ref(initial.getFullYear());
const viewMonth = ref(initial.getMonth());

watch(() => props.modelValue, (value) => {
    const date = parseISO(value);
    if (date) {
        viewYear.value = date.getFullYear();
        viewMonth.value = date.getMonth();
    }
});

const dates = computed(() => monthMatrix(viewYear.value, viewMonth.value));
const holidayDates = computed(() => holidaySet(props.holidays));
const label = computed(() => new Intl.DateTimeFormat('en-MY', { month: 'long', year: 'numeric' }).format(new Date(viewYear.value, viewMonth.value, 1)));

function disabled(date) {
    return isWeekend(date) || holidayDates.value.has(date) || Boolean(props.min && date < props.min);
}

function changeMonth(delta) {
    const date = new Date(viewYear.value, viewMonth.value + delta, 1);
    viewYear.value = date.getFullYear();
    viewMonth.value = date.getMonth();
}

function choose(date) {
    emit('update:modelValue', date);
    open.value = false;
}
</script>

<template>
    <div class="date-picker" @keydown.esc="open = false">
        <button type="button" class="btn date-trigger" @click="open = !open">
            <span class="material-symbols-rounded">calendar_today</span>
            <span>{{ modelValue ? formatDate(modelValue) : placeholder }}</span>
            <span class="material-symbols-rounded" style="margin-left: auto">expand_more</span>
        </button>
        <div v-if="open" class="date-popover">
            <div class="date-popover-head">
                <button type="button" class="icon-button btn-sm" @click="changeMonth(-1)"><span class="material-symbols-rounded">chevron_left</span></button>
                <strong>{{ label }}</strong>
                <button type="button" class="icon-button btn-sm" @click="changeMonth(1)"><span class="material-symbols-rounded">chevron_right</span></button>
            </div>
            <div class="calendar-grid">
                <div v-for="(day, index) in ['M', 'T', 'W', 'T', 'F', 'S', 'S']" :key="index" class="calendar-weekday">{{ day }}</div>
                <button
                    v-for="cell in dates"
                    :key="cell.iso"
                    type="button"
                    class="date-cell"
                    :class="{ selected: cell.iso === modelValue, outside: !cell.inMonth, holiday: isHoliday(cell.iso, holidays) }"
                    :disabled="disabled(cell.iso)"
                    @click="choose(cell.iso)"
                >
                    {{ cell.day }}
                </button>
            </div>
            <div style="margin-top: 8px; font-size: 10px; color: var(--muted)">Weekends and public holidays are unavailable.</div>
        </div>
    </div>
</template>
