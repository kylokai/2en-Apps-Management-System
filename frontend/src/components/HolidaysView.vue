<script setup>
import { computed, reactive, ref } from 'vue';
import { errorMessage } from '../api';
import { addHoliday, holidays, notify, removeHoliday, role } from '../store';
import { formatDate } from '../utils';

const search = ref('');
const source = ref('');
const year = ref('');
const showAdd = ref(false);
const deleteTarget = ref(null);
const busy = ref(false);

const form = reactive({
    name: '',
    date: '',
    source: 'Federal',
    state: 'All',
    repl: '—',
});

const canEdit = computed(() => ['boss', 'hr_admin'].includes(role.value));
const years = computed(() => [...new Set(holidays.value.map((holiday) => holiday.year))].sort((a, b) => b - a));
const filtered = computed(() => holidays.value.filter((holiday) => {
    const matches = !search.value || `${holiday.name} ${holiday.state}`.toLowerCase().includes(search.value.toLowerCase());
    return matches && (!source.value || holiday.source === source.value) && (!year.value || String(holiday.year) === year.value);
}));

function reset() {
    form.name = '';
    form.date = '';
    form.source = 'Federal';
    form.state = 'All';
    form.repl = '—';
}

async function save() {
    if (!form.name.trim() || !form.date) {
        notify('Holiday name and date are required.', 'warning');
        return;
    }
    busy.value = true;
    try {
        await addHoliday({ ...form, name: form.name.trim(), year: Number(form.date.slice(0, 4)) });
        showAdd.value = false;
        reset();
    } catch (error) {
        notify(errorMessage(error, 'Unable to add holiday.'), 'danger');
    } finally {
        busy.value = false;
    }
}

async function remove() {
    busy.value = true;
    try {
        await removeHoliday(deleteTarget.value.id);
        deleteTarget.value = null;
    } catch (error) {
        notify(errorMessage(error, 'Unable to remove holiday.'), 'danger');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div>
        <div class="view-header">
            <div>
                <div class="eyebrow">Planning</div>
                <h1>Public holidays</h1>
                <p>Federal, state, and company holidays used in working-day calculations.</p>
            </div>
            <div class="header-actions">
                <span class="chip">{{ holidays.length }} holidays</span>
                <button v-if="canEdit" class="btn btn-primary" type="button" @click="showAdd = true"><span class="material-symbols-rounded">add</span> Add holiday</button>
            </div>
        </div>

        <section class="card">
            <div class="card-head">
                <div class="filter-row">
                    <input v-model="search" class="input grow" placeholder="Search holiday or state" />
                    <select v-model="source" class="select"><option value="">All sources</option><option value="Federal">Federal</option><option value="State">State</option><option value="Company">Company</option></select>
                    <select v-model="year" class="select"><option value="">All years</option><option v-for="item in years" :key="item" :value="String(item)">{{ item }}</option></select>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Holiday</th><th>Date</th><th>Source</th><th>State scope</th><th>Replacement</th><th>Year</th><th v-if="canEdit"></th></tr></thead>
                    <tbody>
                        <tr v-for="holiday in filtered" :key="holiday.id">
                            <td><strong>{{ holiday.name }}</strong><div style="font-size: 10px; color: var(--muted)">{{ holiday.id }}</div></td>
                            <td>{{ formatDate(holiday.date) }}</td>
                            <td><span class="badge" :class="holiday.source === 'Federal' ? 'badge-info' : holiday.source === 'State' ? 'badge-warning' : 'badge-success'">{{ holiday.source }}</span></td>
                            <td>{{ holiday.state }}</td>
                            <td>{{ holiday.repl || '—' }}</td>
                            <td>{{ holiday.year }}</td>
                            <td v-if="canEdit"><button class="btn btn-sm btn-ghost" type="button" @click="deleteTarget = holiday">Delete</button></td>
                        </tr>
                        <tr v-if="!filtered.length"><td colspan="7"><div class="empty"><span class="material-symbols-rounded">event_busy</span><strong>No holidays found</strong>Try changing filters.</div></td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div v-if="showAdd" class="modal-backdrop" @click.self="showAdd = false">
            <div class="modal small">
                <div class="modal-head"><strong>Add public holiday</strong><button class="icon-button" type="button" @click="showAdd = false"><span class="material-symbols-rounded">close</span></button></div>
                <div class="modal-body grid" style="gap: 14px">
                    <div class="field"><label>Holiday name</label><input v-model="form.name" class="input" placeholder="e.g. Deepavali" /></div>
                    <div class="field"><label>Date</label><input v-model="form.date" class="input" type="date" /></div>
                    <div class="grid grid-2">
                        <div class="field"><label>Source</label><select v-model="form.source" class="select"><option>Federal</option><option>State</option><option>Company</option></select></div>
                        <div class="field"><label>State scope</label><select v-model="form.state" class="select"><option>All</option><option>SELANGOR</option><option>WP_PUTRAJAYA</option><option>JOHOR</option><option>PULAU_PINANG</option></select></div>
                    </div>
                    <div class="field"><label>Replacement date</label><input v-model="form.repl" class="input" placeholder="—" /></div>
                </div>
                <div class="modal-foot"><button class="btn btn-ghost" type="button" @click="showAdd = false">Cancel</button><button class="btn btn-primary" type="button" :disabled="busy" @click="save">{{ busy ? 'Saving…' : 'Add holiday' }}</button></div>
            </div>
        </div>

        <div v-if="deleteTarget" class="modal-backdrop" @click.self="deleteTarget = null">
            <div class="modal small">
                <div class="modal-head"><strong>Remove holiday</strong><button class="icon-button" type="button" @click="deleteTarget = null"><span class="material-symbols-rounded">close</span></button></div>
                <div class="modal-body">Remove <strong>{{ deleteTarget.name }}</strong> on {{ formatDate(deleteTarget.date) }}? Existing leave calculations will no longer exclude this date.</div>
                <div class="modal-foot"><button class="btn btn-ghost" type="button" @click="deleteTarget = null">Keep holiday</button><button class="btn btn-danger" type="button" :disabled="busy" @click="remove">Remove</button></div>
            </div>
        </div>
    </div>
</template>
