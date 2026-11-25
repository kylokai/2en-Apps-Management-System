<script setup>
import { computed, ref } from 'vue';
import RequestDetail from './RequestDetail.vue';
import { holidays, isActionable, me, requests, role, setScreen, state, canSeeRequest } from '../store';
import { formatDate, initials, LEAVE_TYPES, statusMeta, todayISO, typeMeta } from '../utils';

const selected = ref(null);

const visible = computed(() => requests.value.filter(canSeeRequest));
const myPending = computed(() => visible.value.filter((request) => request.status === 'PENDING').length);
const actionCount = computed(() => requests.value.filter(isActionable).length);
const nextHoliday = computed(() => holidays.value.find((holiday) => holiday.date >= todayISO()) || null);
const approvedThisMonth = computed(() => {
    const month = todayISO().slice(0, 7);
    return visible.value.filter((request) => request.status === 'APPROVED' && String(request.start).startsWith(month)).length;
});
const balances = computed(() => LEAVE_TYPES.filter((type) => Object.prototype.hasOwnProperty.call(me.value?.balance_json || {}, type.code)));
const recent = computed(() => visible.value.slice(0, 6));

const quickActions = computed(() => {
    const actions = [
        { id: 'apply', label: 'Apply leave', icon: 'add_circle' },
        { id: 'requests', label: 'My requests', icon: 'description' },
        { id: 'calendar', label: 'Team calendar', icon: 'calendar_month' },
        { id: 'inbox', label: 'Approvals', icon: 'inbox' },
        { id: 'holidays', label: 'Holidays', icon: 'event' },
    ];
    return actions.filter((action) => {
        if (action.id === 'inbox' || action.id === 'holidays') return ['boss', 'hr_admin', 'manager'].includes(role.value);
        return true;
    });
});

function openRequest(request) {
    selected.value = request;
}
</script>

<template>
    <div class="grid" style="gap: 22px">
        <div class="view-header" style="margin-bottom: 0">
            <div>
                <div class="eyebrow">Overview</div>
                <h1>Welcome back, {{ state.user?.name?.split(' ')[0] || 'there' }}</h1>
                <p>Here is your leave position at a glance. Last synced {{ state.lastSync || 'just now' }}.</p>
            </div>
            <div class="header-actions">
                <button class="btn btn-primary" type="button" @click="setScreen('apply')"><span class="material-symbols-rounded">add</span> Apply leave</button>
                <button class="btn" type="button" @click="setScreen('requests')"><span class="material-symbols-rounded">list_alt</span> My requests</button>
            </div>
        </div>

        <div class="grid grid-4">
            <div class="stat-card">
                <div class="stat-icon"><span class="material-symbols-rounded">pending_actions</span></div>
                <div><div class="stat-label">Pending requests</div><div class="stat-value">{{ myPending }}</div><div class="stat-note">Visible to your role</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><span class="material-symbols-rounded">fact_check</span></div>
                <div><div class="stat-label">Needs your action</div><div class="stat-value">{{ actionCount }}</div><div class="stat-note">Waiting in your inbox</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><span class="material-symbols-rounded">check_circle</span></div>
                <div><div class="stat-label">Approved this month</div><div class="stat-value">{{ approvedThisMonth }}</div><div class="stat-note">Across visible team</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><span class="material-symbols-rounded">palm_tree</span></div>
                <div><div class="stat-label">Annual balance</div><div class="stat-value">{{ me?.balance_json?.AL ?? 0 }}</div><div class="stat-note">Days available</div></div>
            </div>
        </div>

        <div class="grid grid-23">
            <div class="grid" style="gap: 16px">
                <section class="card">
                    <div class="card-head"><div><strong>Recent leave requests</strong><p>Latest activity across your visibility</p></div><button class="btn btn-sm" type="button" @click="setScreen('requests')">View all</button></div>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>Applicant</th><th>Leave</th><th>Dates</th><th>Days</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="request in recent" :key="request.id">
                                    <td><div class="profile-cell"><span class="avatar">{{ initials(request.owner) }}</span><div><strong>{{ request.owner }}</strong><span>{{ request.owner_staff_id }}</span></div></div></td>
                                    <td><span class="chip">{{ typeMeta(request.type).name }}</span></td>
                                    <td>{{ formatDate(request.start, { day: '2-digit', month: 'short' }) }} – {{ formatDate(request.end, { day: '2-digit', month: 'short' }) }}</td>
                                    <td>{{ request.days }}</td>
                                    <td><span class="badge" :class="`badge-${statusMeta(request.status).tone}`">{{ statusMeta(request.status).label }}</span></td>
                                    <td><button class="btn btn-sm btn-ghost" type="button" @click="openRequest(request)">Open</button></td>
                                </tr>
                                <tr v-if="!recent.length"><td colspan="6"><div class="empty"><span class="material-symbols-rounded">inbox</span><strong>No requests yet</strong>New leave requests will appear here.</div></td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head"><div><strong>Quick actions</strong><p>Jump straight into a task</p></div></div>
                    <div class="card-body type-grid">
                        <button v-for="action in quickActions" :key="action.id" type="button" class="type-card" @click="setScreen(action.id)">
                            <div class="stat-icon"><span class="material-symbols-rounded">{{ action.icon }}</span></div>
                            <div><strong>{{ action.label }}</strong><span>Open {{ action.label.toLowerCase() }}</span></div>
                        </button>
                    </div>
                </section>
            </div>

            <div class="grid" style="gap: 16px">
                <section class="card">
                    <div class="card-head"><strong>Leave balances</strong><span class="chip">Current year</span></div>
                    <div class="card-body grid" style="gap: 14px">
                        <div v-for="balance in balances" :key="balance.code">
                            <div style="display: flex; justify-content: space-between; font-size: 11px; margin-bottom: 6px"><strong>{{ balance.name }}</strong><span>{{ me.balance_json[balance.code] }} / {{ balance.max }}</span></div>
                            <div class="progress"><div class="progress-bar" :style="{ width: `${Math.min(100, (Number(me.balance_json[balance.code]) / balance.max) * 100)}%` }"></div></div>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head"><strong>Next public holiday</strong></div>
                    <div class="card-body" v-if="nextHoliday">
                        <div class="stat-icon" style="margin-bottom: 12px"><span class="material-symbols-rounded">event_available</span></div>
                        <strong style="font-size: 14px">{{ nextHoliday.name }}</strong>
                        <div class="inline-meta" style="margin-top: 6px"><span class="material-symbols-rounded">calendar_today</span>{{ formatDate(nextHoliday.date) }}</div>
                        <div class="inline-meta" style="margin-top: 4px"><span class="material-symbols-rounded">place</span>{{ nextHoliday.state }}</div>
                    </div>
                    <div class="card-body" v-else><div class="empty">No upcoming holidays found.</div></div>
                </section>
            </div>
        </div>

        <RequestDetail v-if="selected" :request="selected" mode="view" @close="selected = null" />
    </div>
</template>
