<script setup>
import { computed, ref } from 'vue';
import RequestDetail from './RequestDetail.vue';
import { errorMessage } from '../api';
import { decideLeave, isActionable, notify, requests } from '../store';
import { formatDate, initials, LEAVE_TYPES, typeMeta } from '../utils';

const search = ref('');
const typeFilter = ref('');
const deptFilter = ref('');
const selected = ref(null);
const checked = ref([]);
const bulkRemark = ref('');
const busy = ref(false);

const queue = computed(() => requests.value.filter(isActionable));
const filtered = computed(() => queue.value.filter((request) => {
    const matchesSearch = !search.value || `${request.id} ${request.owner} ${request.reason}`.toLowerCase().includes(search.value.toLowerCase());
    return matchesSearch
        && (!typeFilter.value || request.type === typeFilter.value)
        && (!deptFilter.value || request.dept === deptFilter.value);
}));
const departments = computed(() => [...new Set(queue.value.map((request) => request.dept).filter(Boolean))].sort());

async function decide(payload) {
    if (!selected.value) return;
    busy.value = true;
    try {
        await decideLeave(selected.value.id, payload.decision, payload.remark);
        selected.value = null;
    } catch (error) {
        notify(errorMessage(error, 'Unable to process decision.'), 'danger');
    } finally {
        busy.value = false;
    }
}

async function bulkApprove() {
    if (!checked.value.length) {
        notify('Select at least one request.', 'warning');
        return;
    }
    busy.value = true;
    try {
        for (const id of [...checked.value]) {
            await decideLeave(id, 'approve', bulkRemark.value);
        }
        checked.value = [];
        bulkRemark.value = '';
        notify('Selected requests approved.', 'success');
    } catch (error) {
        notify(errorMessage(error, 'Unable to approve selected requests.'), 'danger');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div>
        <div class="view-header">
            <div>
                <div class="eyebrow">Leave</div>
                <h1>Approvals / Inbox</h1>
                <p>Review requests waiting at your step of the approval chain.</p>
            </div>
            <div class="header-actions"><span class="chip"><span class="material-symbols-rounded">pending_actions</span>{{ queue.length }} waiting</span></div>
        </div>

        <div class="grid grid-3" style="margin-bottom: 16px">
            <div class="stat-card"><div class="stat-icon"><span class="material-symbols-rounded">inbox</span></div><div><div class="stat-label">Action required</div><div class="stat-value">{{ queue.length }}</div><div class="stat-note">Requests at your step</div></div></div>
            <div class="stat-card"><div class="stat-icon"><span class="material-symbols-rounded">groups</span></div><div><div class="stat-label">Departments</div><div class="stat-value">{{ departments.length }}</div><div class="stat-note">With pending approvals</div></div></div>
            <div class="stat-card"><div class="stat-icon"><span class="material-symbols-rounded">schedule</span></div><div><div class="stat-label">Oldest wait</div><div class="stat-value">{{ queue.length ? queue[queue.length - 1].submitted.split(',')[0] : '—' }}</div><div class="stat-note">Submitted on</div></div></div>
        </div>

        <section class="card">
            <div class="card-head" style="align-items: flex-start; flex-wrap: wrap">
                <div class="filter-row">
                    <input v-model="search" class="input grow" placeholder="Search request or applicant" />
                    <select v-model="typeFilter" class="select"><option value="">All types</option><option v-for="type in LEAVE_TYPES" :key="type.code" :value="type.code">{{ type.name }}</option></select>
                    <select v-model="deptFilter" class="select"><option value="">All departments</option><option v-for="dept in departments" :key="dept" :value="dept">{{ dept }}</option></select>
                </div>
                <div class="filter-row">
                    <input v-model="bulkRemark" class="input" placeholder="Bulk remark (optional)" />
                    <button class="btn btn-primary btn-sm" type="button" :disabled="busy || !checked.length" @click="bulkApprove">Approve selected ({{ checked.length }})</button>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th><input v-model="checked" type="checkbox" value="all" @change="checked = $event.target.checked ? filtered.map((request) => request.id) : []" /></th><th>Request</th><th>Applicant</th><th>Leave</th><th>Period</th><th>Current step</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="request in filtered" :key="request.id">
                            <td><input v-model="checked" type="checkbox" :value="request.id" /></td>
                            <td><strong>{{ request.id }}</strong><div style="font-size: 10px; color: var(--muted)">{{ request.submitted }}</div></td>
                            <td><div class="profile-cell"><span class="avatar">{{ initials(request.owner) }}</span><div><strong>{{ request.owner }}</strong><span>{{ request.dept }}</span></div></div></td>
                            <td><span class="chip">{{ typeMeta(request.type).name }}</span><div style="font-size: 10px; color: var(--muted)">{{ request.days }} day(s)</div></td>
                            <td>{{ formatDate(request.start, { day: '2-digit', month: 'short' }) }} – {{ formatDate(request.end, { day: '2-digit', month: 'short' }) }}</td>
                            <td>{{ request.steps?.[Math.max(request.step - 1, 0)]?.name || 'Review' }}</td>
                            <td><button class="btn btn-sm btn-primary" type="button" @click="selected = request">Review</button></td>
                        </tr>
                        <tr v-if="!filtered.length"><td colspan="7"><div class="empty"><span class="material-symbols-rounded">task_alt</span><strong>You are all caught up</strong>No requests need your action right now.</div></td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <RequestDetail v-if="selected" :request="selected" mode="inbox" :busy="busy" @close="selected = null" @decide="decide" />
    </div>
</template>
