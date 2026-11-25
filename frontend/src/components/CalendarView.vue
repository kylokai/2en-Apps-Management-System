<script setup>
import { computed, ref } from 'vue';
import RequestDetail from './RequestDetail.vue';
import { canSeeRequest, holidays, me, requests, role, setScreen } from '../store';
import { formatDate, LEAVE_TYPES, monthMatrix, parseISO, todayISO, typeMeta } from '../utils';

const current = parseISO(todayISO()) || new Date();
const year = ref(current.getFullYear());
const month = ref(current.getMonth());
const dept = ref('');
const selected = ref(null);

const label = computed(() => new Intl.DateTimeFormat('en-MY', { month: 'long', year: 'numeric' }).format(new Date(year.value, month.value, 1)));
const cells = computed(() => monthMatrix(year.value, month.value));
const privileged = computed(() => ['boss', 'hr_admin'].includes(role.value));
const departments = computed(() => [...new Set(requests.value.map((request) => request.dept).filter(Boolean))].sort());
const scoped = computed(() => requests.value.filter((request) => {
    if (!canSeeRequest(request)) return false;
    if (!dept.value) return true;
    return request.dept === dept.value;
}));
const approved = computed(() => scoped.value.filter((request) => request.status === 'APPROVED'));

function change(delta) {
    const date = new Date(year.value, month.value + delta, 1);
    year.value = date.getFullYear();
    month.value = date.getMonth();
}

function holidaysOn(iso) {
    return holidays.value.filter((holiday) => holiday.date === iso);
}

function leavesOn(iso) {
    return approved.value.filter((request) => iso >= request.start && iso <= request.end);
}

function shortName(request) {
    return `${request.owner.split(' ')[0]} · ${typeMeta(request.type).code}`;
}
</script>

<template>
    <div>
        <div class="view-header">
            <div>
                <div class="eyebrow">Planning</div>
                <h1>Leave calendar</h1>
                <p>Approved leave and public holidays in one shared month view.</p>
            </div>
            <div class="header-actions">
                <select v-if="privileged" v-model="dept" class="select"><option value="">All departments</option><option v-for="item in departments" :key="item" :value="item">{{ item }}</option></select>
                <button v-if="['boss', 'hr_admin'].includes(role)" class="btn btn-primary" type="button" @click="setScreen('holidays')"><span class="material-symbols-rounded">event</span> Manage holidays</button>
            </div>
        </div>

        <div class="legend" style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 14px; font-size: 11px; color: var(--muted)">
            <span class="inline-meta"><span class="badge badge-info">Leave</span> Approved leave</span>
            <span class="inline-meta"><span class="badge badge-warning">Holiday</span> Public holiday</span>
            <span v-if="me" class="chip">Viewing as {{ me.full_name }}</span>
        </div>

        <section class="card calendar">
            <div class="calendar-head">
                <div style="display: flex; align-items: center; gap: 10px">
                    <button class="icon-button" type="button" @click="change(-1)"><span class="material-symbols-rounded">chevron_left</span></button>
                    <strong style="font-size: 15px">{{ label }}</strong>
                    <button class="icon-button" type="button" @click="change(1)"><span class="material-symbols-rounded">chevron_right</span></button>
                </div>
                <button class="btn btn-sm" type="button" @click="year = current.getFullYear(); month = current.getMonth()">Today</button>
            </div>
            <div class="calendar-grid">
                <div v-for="(day, index) in ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']" :key="index" class="calendar-weekday">{{ day }}</div>
                <div v-for="cell in cells" :key="cell.iso" class="calendar-cell" :class="{ muted: !cell.inMonth }">
                    <div class="calendar-day" :class="{ today: cell.iso === todayISO() }">{{ cell.day }}</div>
                    <div v-for="holiday in holidaysOn(cell.iso)" :key="holiday.id" class="calendar-event holiday" :title="holiday.name">{{ holiday.name }}</div>
                    <div v-for="request in leavesOn(cell.iso)" :key="request.id" class="calendar-event leave" :title="`${request.owner} · ${formatDate(request.start)} – ${formatDate(request.end)}`" @click="selected = request">{{ shortName(request) }}</div>
                </div>
            </div>
        </section>

        <section class="card" style="margin-top: 16px">
            <div class="card-head"><div><strong>Approved leave in this view</strong><p>{{ approved.length }} request(s)</p></div></div>
            <div class="card-body grid grid-3">
                <button v-for="request in approved" :key="request.id" type="button" class="type-card" @click="selected = request">
                    <div class="stat-icon"><span class="material-symbols-rounded">{{ typeMeta(request.type).icon }}</span></div>
                    <div><strong>{{ request.owner }}</strong><span>{{ LEAVE_TYPES.find((type) => type.code === request.type)?.name }} · {{ formatDate(request.start, { day: '2-digit', month: 'short' }) }} – {{ formatDate(request.end, { day: '2-digit', month: 'short' }) }}</span></div>
                </button>
                <div v-if="!approved.length" class="empty" style="grid-column: 1 / -1"><span class="material-symbols-rounded">event_available</span><strong>No approved leave</strong>Approved requests will appear on this calendar.</div>
            </div>
        </section>

        <RequestDetail v-if="selected" :request="selected" mode="view" @close="selected = null" />
    </div>
</template>
