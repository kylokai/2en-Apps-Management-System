<script setup>
import { computed } from 'vue';
import { canSeeRequest, me, role, requests, state } from '../store';
import { formatDate, initials, LEAVE_TYPES, statusMeta, typeMeta } from '../utils';

const props = defineProps({
    screen: { type: String, required: true },
});

const visible = computed(() => requests.value.filter(canSeeRequest));
const balances = computed(() => me.value?.balance_json || {});
const entitlement = (code) => LEAVE_TYPES.find((type) => type.code === code)?.max || 0;

const ledger = computed(() => LEAVE_TYPES.filter((type) => Object.prototype.hasOwnProperty.call(balances.value, type.code)).map((type) => {
    const used = visible.value.filter((request) => request.type === type.code && request.status === 'APPROVED').reduce((sum, request) => sum + Number(request.days || 0), 0);
    const balance = Number(balances.value[type.code] || 0);
    return { ...type, balance, used, entitlement: entitlement(type.code) };
}));

const statusRows = computed(() => Object.keys(statusMeta).map((status) => ({ label: statusMeta[status].label, value: visible.value.filter((request) => request.status === status).length, tone: statusMeta[status].tone })));
const typeRows = computed(() => LEAVE_TYPES.map((type) => ({ label: type.name, value: visible.value.filter((request) => request.type === type.code).length })).filter((row) => row.value > 0));
const deptRows = computed(() => [...new Set(visible.value.map((request) => request.dept).filter(Boolean))].map((dept) => ({ label: dept, value: visible.value.filter((request) => request.dept === dept).length })));
const maxCount = computed(() => Math.max(1, ...typeRows.value.map((row) => row.value)));
const auditRows = computed(() => visible.value.flatMap((request) => (request.timeline || []).map((item) => ({ ...item, request }))).slice(0, 40));

const workflowByRole = computed(() => {
    if (['boss', 'hr_admin'].includes(role.value)) return ['Substitute acknowledgement', 'Department Manager review', 'HR Admin validation', 'Boss final approval'];
    if (role.value === 'manager') return ['Substitute acknowledgement', 'Department Manager review', 'HR Admin validation'];
    return ['Substitute acknowledgement', 'Department Manager review', 'HR Admin validation', 'Boss final approval'];
});

function exportReport() {
    const header = ['ID', 'Applicant', 'Staff ID', 'Type', 'Start', 'End', 'Days', 'Status', 'Department'];
    const rows = visible.value.map((request) => [request.id, request.owner, request.owner_staff_id, request.type, request.start, request.end, request.days, request.status, request.dept]);
    const csv = [header, ...rows].map((row) => row.map((cell) => `"${String(cell ?? '').replaceAll('"', '""')}"`).join(',')).join('\n');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = `leave-report-${new Date().toISOString().slice(0, 10)}.csv`;
    link.click();
    URL.revokeObjectURL(url);
}
</script>

<template>
    <div>
        <template v-if="props.screen === 'leavetypes'">
            <div class="view-header"><div><div class="eyebrow">Administration</div><h1>Leave types & policy</h1><p>Entitlements and rules applied to every request.</p></div></div>
            <div class="grid grid-3">
                <section v-for="type in LEAVE_TYPES" :key="type.code" class="card">
                    <div class="card-head"><div style="display: flex; gap: 10px; align-items: center"><div class="stat-icon"><span class="material-symbols-rounded">{{ type.icon }}</span></div><div><strong>{{ type.name }}</strong><p>{{ type.code }}</p></div></div><span class="chip">{{ balances[type.code] ?? '—' }} left</span></div>
                    <div class="card-body grid" style="gap: 8px; font-size: 11px; color: var(--muted)">
                        <div class="inline-meta"><span class="material-symbols-rounded">description</span>{{ type.desc }}</div>
                        <div class="inline-meta"><span class="material-symbols-rounded">event</span>{{ type.note }}</div>
                        <div class="inline-meta"><span class="material-symbols-rounded">numbers</span>Max {{ type.max }} days per entitlement</div>
                    </div>
                </section>
            </div>
        </template>

        <template v-else-if="props.screen === 'workflow'">
            <div class="view-header"><div><div class="eyebrow">Administration</div><h1>Approval workflow</h1><p>How a request moves from submission to HR record.</p></div></div>
            <section class="card"><div class="card-body grid grid-4">
                <div v-for="(step, index) in workflowByRole" :key="step" style="border: 1px solid var(--border); border-radius: 14px; padding: 16px; position: relative">
                    <div class="stat-icon" style="margin-bottom: 12px"><span class="material-symbols-rounded">{{ index === 0 ? 'person_search' : index === 1 ? 'supervisor_account' : index === 2 ? 'badge' : 'approval' }}</span></div>
                    <span class="chip">Step {{ index + 1 }}</span>
                    <strong style="display: block; margin-top: 8px; font-size: 13px">{{ step }}</strong>
                    <p style="color: var(--muted); font-size: 11px; margin: 6px 0 0">Each action is timestamped and stored in the request timeline.</p>
                </div>
            </div></section>
            <div class="attention" style="margin-top: 16px"><span class="material-symbols-rounded">info</span><span>Annual, replacement, unpaid, paternity, and maternity leave require a substitute or an approved waiver.</span></div>
        </template>

        <template v-else-if="props.screen === 'ledger'">
            <div class="view-header"><div><div class="eyebrow">Administration</div><h1>Balance ledger</h1><p>Current entitlement, usage, and remaining days.</p></div></div>
            <section class="card"><div class="table-wrap"><table class="data-table">
                <thead><tr><th>Leave type</th><th>Entitlement</th><th>Used (approved)</th><th>Remaining</th><th>Utilisation</th></tr></thead>
                <tbody><tr v-for="row in ledger" :key="row.code"><td><span class="chip">{{ row.name }}</span></td><td>{{ row.entitlement }}</td><td>{{ row.used }}</td><td><strong>{{ row.balance }}</strong></td><td style="min-width: 180px"><div class="progress"><div class="progress-bar" :style="{ width: `${Math.min(100, (row.used / row.entitlement) * 100)}%` }"></div></div></td></tr></tbody>
            </table></div></section>
        </template>

        <template v-else-if="props.screen === 'reports'">
            <div class="view-header"><div><div class="eyebrow">Insights</div><h1>Leave reports</h1><p>Request distribution across your visible scope.</p></div><div class="header-actions"><button class="btn btn-primary" type="button" @click="exportReport"><span class="material-symbols-rounded">download</span> Export CSV</button></div></div>
            <div class="grid grid-23">
                <section class="card"><div class="card-head"><strong>Requests by leave type</strong></div><div class="card-body grid" style="gap: 12px"><div v-for="row in typeRows" :key="row.label"><div style="display: flex; justify-content: space-between; font-size: 11px"><span>{{ row.label }}</span><strong>{{ row.value }}</strong></div><div class="progress" style="margin-top: 5px"><div class="progress-bar" :style="{ width: `${(row.value / maxCount) * 100}%` }"></div></div></div><div v-if="!typeRows.length" class="empty">No data to report.</div></div></section>
                <section class="card"><div class="card-head"><strong>Status breakdown</strong></div><div class="card-body grid" style="gap: 10px"><div v-for="row in statusRows" :key="row.label" style="display: flex; justify-content: space-between; align-items: center"><span class="badge" :class="`badge-${row.tone}`">{{ row.label }}</span><strong>{{ row.value }}</strong></div><div class="divider"></div><div class="section-title">Departments</div><div v-for="row in deptRows" :key="row.label" style="display: flex; justify-content: space-between; font-size: 11px"><span>{{ row.label }}</span><strong>{{ row.value }}</strong></div></div></section>
            </div>
        </template>

        <template v-else-if="props.screen === 'audit'">
            <div class="view-header"><div><div class="eyebrow">Insights</div><h1>Audit trail</h1><p>Every action recorded on leave requests.</p></div><span class="chip">{{ auditRows.length }} events</span></div>
            <section class="card"><div class="card-body"><div class="timeline"><div v-for="(item, index) in auditRows" :key="`${item.request.id}-${index}`" class="timeline-item"><div class="timeline-dot" :class="String(item.status || '').toLowerCase() === 'ok' ? 'ok' : String(item.status || '').toLowerCase() === 'bad' ? 'bad' : ''"><span class="material-symbols-rounded">{{ String(item.status || '').toLowerCase() === 'ok' ? 'check' : 'history' }}</span></div><div><strong>{{ item.label }} · {{ item.request.id }}</strong><p>{{ item.by || 'System' }} · {{ item.time || '—' }} · {{ item.note || item.request.owner }}</p></div></div><div v-if="!auditRows.length" class="empty"><span class="material-symbols-rounded">history</span><strong>No audit events yet</strong>Actions will appear as requests move through approval.</div></div></div></section>
        </template>

        <template v-else>
            <div class="view-header"><div><div class="eyebrow">Leave</div><h1>{{ state.screen }}</h1></div></div>
        </template>
    </div>
</template>
