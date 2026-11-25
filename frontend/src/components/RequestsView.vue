<script setup>
import { computed, ref } from 'vue';
import RequestDetail from './RequestDetail.vue';
import { errorMessage } from '../api';
import { cancelLeave, canSeeRequest, isOwnRequest, notify, requests, setScreen, state } from '../store';
import { formatDate, initials, LEAVE_TYPES, statusMeta, typeMeta } from '../utils';

const tab = ref('new');
const search = ref('');
const typeFilter = ref('');
const statusFilter = ref('');
const selected = ref(null);
const cancelTarget = ref(null);
const cancelReason = ref('');
const busy = ref(false);

const visible = computed(() => requests.value.filter(canSeeRequest));
const filtered = computed(() => visible.value.filter((request) => {
    const inTab = tab.value === 'new'
        ? ['DRAFT', 'PENDING'].includes(request.status)
        : ['APPROVED', 'REJECTED', 'CANCELLED'].includes(request.status);
    const matchesSearch = !search.value
        || `${request.id} ${request.owner} ${request.reason}`.toLowerCase().includes(search.value.toLowerCase());
    return inTab && matchesSearch
        && (!typeFilter.value || request.type === typeFilter.value)
        && (!statusFilter.value || request.status === statusFilter.value);
}));

const counts = computed(() => ({
    new: visible.value.filter((request) => ['DRAFT', 'PENDING'].includes(request.status)).length,
    history: visible.value.filter((request) => ['APPROVED', 'REJECTED', 'CANCELLED'].includes(request.status)).length,
}));

function detailMode(request) {
    return isOwnRequest(request) && ['DRAFT', 'PENDING'].includes(request.status) ? 'owner' : 'view';
}

function edit(request) {
    selected.value = null;
    state.editingRequest = request;
    setScreen('apply');
}

function askCancel(request) {
    selected.value = null;
    cancelTarget.value = request;
    cancelReason.value = '';
}

async function confirmCancel() {
    if (!cancelReason.value.trim()) {
        notify('Please provide a cancellation reason.', 'warning');
        return;
    }
    busy.value = true;
    try {
        await cancelLeave(cancelTarget.value.id, cancelReason.value.trim());
        cancelTarget.value = null;
    } catch (error) {
        notify(errorMessage(error, 'Unable to cancel request.'), 'danger');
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
                <h1>Leave requests</h1>
                <p>Track submissions, edit drafts, and cancel requests that are no longer needed.</p>
            </div>
            <div class="header-actions">
                <button class="btn btn-primary" type="button" @click="setScreen('apply')"><span class="material-symbols-rounded">add</span> New request</button>
            </div>
        </div>

        <section class="card">
            <div class="card-head" style="align-items: flex-start; flex-wrap: wrap">
                <div class="tabs">
                    <button class="tab" :class="{ active: tab === 'new' }" type="button" @click="tab = 'new'">New · {{ counts.new }}</button>
                    <button class="tab" :class="{ active: tab === 'history' }" type="button" @click="tab = 'history'">History · {{ counts.history }}</button>
                </div>
                <div class="filter-row">
                    <input v-model="search" class="input grow" placeholder="Search ID, name, or reason" />
                    <select v-model="typeFilter" class="select"><option value="">All types</option><option v-for="type in LEAVE_TYPES" :key="type.code" :value="type.code">{{ type.name }}</option></select>
                    <select v-model="statusFilter" class="select"><option value="">All statuses</option><option value="DRAFT">Draft</option><option value="PENDING">Pending</option><option value="APPROVED">Approved</option><option value="REJECTED">Rejected</option><option value="CANCELLED">Cancelled</option></select>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Request</th><th>Applicant</th><th>Leave</th><th>Period</th><th>Days</th><th>Status</th><th>Step</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="request in filtered" :key="request.id">
                            <td><strong>{{ request.id }}</strong><div style="font-size: 10px; color: var(--muted)">{{ request.submitted }}</div></td>
                            <td><div class="profile-cell"><span class="avatar">{{ initials(request.owner) }}</span><div><strong>{{ request.owner }}</strong><span>{{ request.dept || '—' }}</span></div></div></td>
                            <td><span class="chip">{{ typeMeta(request.type).name }}</span></td>
                            <td>{{ formatDate(request.start, { day: '2-digit', month: 'short' }) }} – {{ formatDate(request.end, { day: '2-digit', month: 'short', year: 'numeric' }) }}</td>
                            <td>{{ request.days }}</td>
                            <td><span class="badge" :class="`badge-${statusMeta(request.status).tone}`">{{ statusMeta(request.status).label }}</span></td>
                            <td>{{ request.status === 'PENDING' ? `${request.step} of ${(request.steps || []).length}` : '—' }}</td>
                            <td>
                                <div style="display: flex; gap: 6px">
                                    <button class="btn btn-sm" type="button" @click="selected = request">View</button>
                                    <button v-if="isOwnRequest(request) && request.status === 'DRAFT'" class="btn btn-sm btn-soft" type="button" @click="edit(request)">Edit</button>
                                    <button v-if="isOwnRequest(request) && request.status === 'PENDING'" class="btn btn-sm btn-ghost" type="button" @click="askCancel(request)">Cancel</button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filtered.length"><td colspan="8"><div class="empty"><span class="material-symbols-rounded">search_off</span><strong>No requests found</strong>Try changing filters or tabs.</div></td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <RequestDetail
            v-if="selected"
            :request="selected"
            :mode="detailMode(selected)"
            @close="selected = null"
            @edit="edit(selected)"
            @cancel="askCancel(selected)"
        />

        <div v-if="cancelTarget" class="modal-backdrop" @click.self="cancelTarget = null">
            <div class="modal small">
                <div class="modal-head"><strong>Cancel {{ cancelTarget.id }}</strong><button class="icon-button" type="button" @click="cancelTarget = null"><span class="material-symbols-rounded">close</span></button></div>
                <div class="modal-body">
                    <div class="attention"><span class="material-symbols-rounded">warning</span><span>This will stop the current approval flow. Please provide a reason.</span></div>
                    <div class="field" style="margin-top: 14px"><label>Cancellation reason</label><textarea v-model="cancelReason" class="textarea" placeholder="Why is this request being cancelled?"></textarea></div>
                </div>
                <div class="modal-foot"><button class="btn btn-ghost" type="button" @click="cancelTarget = null">Keep request</button><button class="btn btn-danger" type="button" :disabled="busy" @click="confirmCancel">{{ busy ? 'Cancelling…' : 'Confirm cancellation' }}</button></div>
            </div>
        </div>
    </div>
</template>
