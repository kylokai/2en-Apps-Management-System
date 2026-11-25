import { computed, reactive } from 'vue';
import { api, clearToken, errorMessage, getSavedToken, setToken } from './api';

export const NAV_ITEMS = [
    { id: 'dashboard', label: 'Dashboard', icon: 'space_dashboard', group: 'Overview' },
    { id: 'apply', label: 'Apply Leave', icon: 'add_circle', group: 'Leave' },
    { id: 'requests', label: 'My Requests', icon: 'description', group: 'Leave' },
    { id: 'inbox', label: 'Approvals / Inbox', icon: 'inbox', group: 'Leave' },
    { id: 'calendar', label: 'Calendar', icon: 'calendar_month', group: 'Planning' },
    { id: 'holidays', label: 'Public Holidays', icon: 'event', group: 'Planning' },
    { id: 'leavetypes', label: 'Leave Types & Policy', icon: 'rule', group: 'Administration' },
    { id: 'workflow', label: 'Approval Workflow', icon: 'account_tree', group: 'Administration' },
    { id: 'ledger', label: 'Balance Ledger', icon: 'calculate', group: 'Administration' },
    { id: 'reports', label: 'Reports', icon: 'bar_chart', group: 'Insights' },
    { id: 'audit', label: 'Audit Trail', icon: 'history', group: 'Insights' },
];

const ROLE_ACCESS = {
    boss: ['dashboard', 'apply', 'requests', 'calendar', 'inbox', 'leavetypes', 'workflow', 'holidays', 'ledger', 'reports', 'audit'],
    hr_admin: ['dashboard', 'apply', 'requests', 'calendar', 'inbox', 'leavetypes', 'workflow', 'holidays', 'ledger', 'reports', 'audit'],
    manager: ['dashboard', 'apply', 'requests', 'calendar', 'inbox', 'reports'],
    staff: ['dashboard', 'apply', 'requests', 'calendar'],
    intern: ['dashboard', 'apply', 'requests', 'calendar'],
};

const emptyBundle = () => ({
    requests: [],
    people: [],
    holidays: [],
    notifications: [],
    unread: 0,
    departments: [],
    positions: [],
    stations: [],
});

export const state = reactive({
    token: getSavedToken(),
    user: null,
    loading: false,
    initializing: Boolean(getSavedToken()),
    screen: 'dashboard',
    dark: localStorage.getItem('leave_dark') === '1',
    sidebarOpen: false,
    notificationOpen: false,
    bundle: emptyBundle(),
    toast: [],
    editingRequest: null,
    lastSync: '',
});

export const isAuthenticated = computed(() => Boolean(state.token && state.user));
export const me = computed(() => {
    const email = String(state.user?.email || '').toLowerCase();
    return state.bundle.people.find((person) => String(person.email || '').toLowerCase() === email) || null;
});
export const role = computed(() => me.value?.role || 'staff');
export const requests = computed(() => state.bundle.requests || []);
export const holidays = computed(() => state.bundle.holidays || []);
export const notifications = computed(() => state.bundle.notifications || []);

export function canAccess(screen) {
    return (ROLE_ACCESS[role.value] || ROLE_ACCESS.staff).includes(screen);
}

export function isOwnRequest(request) {
    return Boolean(request && me.value && request.owner_staff_id === me.value.staff_id);
}

export function canSeeRequest(request) {
    if (!request) return false;
    if (['boss', 'hr_admin'].includes(role.value)) return true;
    if (role.value === 'manager') {
        return isOwnRequest(request) || (Boolean(me.value?.department_code) && request.dept === me.value.department_code);
    }
    return isOwnRequest(request);
}

export function isActionable(request) {
    if (!request || String(request.status).toUpperCase() !== 'PENDING') return false;
    const stepRole = String(request.steps?.[Math.max(Number(request.step || 1) - 1, 0)]?.role || '').toLowerCase();
    if (!stepRole) return false;
    if (stepRole === 'staff') return Boolean(me.value && request.handover === me.value.full_name);
    if (stepRole === 'manager') return role.value === 'manager' && canSeeRequest(request) && !isOwnRequest(request);
    if (stepRole === 'hr_admin' || stepRole === 'boss') return role.value === stepRole;
    return false;
}

export function applyDark() {
    document.documentElement.classList.toggle('dark', state.dark);
    localStorage.setItem('leave_dark', state.dark ? '1' : '0');
}

export function toggleDark() {
    state.dark = !state.dark;
    applyDark();
}

export function notify(message, tone = 'success') {
    const id = `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    state.toast.push({ id, message, tone });
    window.setTimeout(() => {
        const index = state.toast.findIndex((item) => item.id === id);
        if (index >= 0) state.toast.splice(index, 1);
    }, 3800);
}

function applyBundle(data) {
    const bundle = data?.bundle && Array.isArray(data.bundle.requests) ? data.bundle : data;
    if (!bundle || typeof bundle !== 'object') return;
    if (Array.isArray(bundle.requests)) state.bundle.requests = bundle.requests;
    if (Array.isArray(bundle.people)) state.bundle.people = bundle.people;
    if (Array.isArray(bundle.holidays)) state.bundle.holidays = bundle.holidays;
    if (Array.isArray(bundle.notifications)) state.bundle.notifications = bundle.notifications;
    if (typeof bundle.unread === 'number') state.bundle.unread = bundle.unread;
    if (Array.isArray(bundle.departments)) state.bundle.departments = bundle.departments;
    if (Array.isArray(bundle.positions)) state.bundle.positions = bundle.positions;
    if (Array.isArray(bundle.stations)) state.bundle.stations = bundle.stations;
    if (bundle.user) state.user = bundle.user;
    state.lastSync = new Date().toLocaleTimeString('en-MY', { hour: '2-digit', minute: '2-digit' });
}

export async function load() {
    state.loading = true;
    try {
        const { data } = await api.get('/leave/bootstrap');
        applyBundle(data);
        if (!canAccess(state.screen)) state.screen = 'dashboard';
    } catch (error) {
        notify(errorMessage(error, 'Unable to load leave data.'), 'danger');
        throw error;
    } finally {
        state.loading = false;
        state.initializing = false;
    }
}

export async function login(credentials) {
    state.loading = true;
    try {
        const { data } = await api.post('/login', credentials);
        setToken(data.token);
        state.token = data.token;
        state.user = data.user;
        await load();
        notify(`Welcome back, ${data.user.name.split(' ')[0]}.`);
    } finally {
        state.loading = false;
    }
}

export async function logout() {
    try {
        await api.post('/logout');
    } catch {
        clearToken();
    }
    clearToken();
    state.token = '';
    state.user = null;
    state.bundle = emptyBundle();
    state.screen = 'dashboard';
    state.notificationOpen = false;
}

export function handleUnauthorized() {
    state.token = '';
    state.user = null;
    state.bundle = emptyBundle();
    state.screen = 'dashboard';
    notify('Session expired. Please sign in again.', 'warning');
}

export function setScreen(screen) {
    if (!canAccess(screen)) {
        notify('You do not have access to that screen.', 'warning');
        return;
    }
    state.screen = screen;
    state.sidebarOpen = false;
    state.notificationOpen = false;
    if (screen !== 'apply') state.editingRequest = null;
}

export async function submitLeave(payload) {
    const body = payload.file instanceof File ? new FormData() : { ...payload };
    if (body instanceof FormData) {
        Object.entries(payload).forEach(([key, value]) => {
            if (value !== null && value !== undefined && value !== '') body.append(key, value);
        });
    }
    const { data } = await api.post('/leave/requests', body);
    applyBundle(data);
    notify(payload.edit_id ? 'Leave request updated.' : payload.save_draft ? 'Draft saved.' : 'Leave request submitted.');
    return data;
}

export async function decideLeave(id, decision, remark) {
    const { data } = await api.post(`/leave/requests/${encodeURIComponent(id)}/decide`, { decision, remark });
    applyBundle(data);
    notify(`Request ${decision === 'clarify' ? 'returned for clarification' : `${decision}d`}.`);
    return data;
}

export async function cancelLeave(id, reason) {
    const { data } = await api.post(`/leave/requests/${encodeURIComponent(id)}/cancel`, { reason });
    applyBundle(data);
    notify('Leave request cancelled.', 'warning');
    return data;
}

export async function addHoliday(payload) {
    const { data } = await api.post('/holidays', payload);
    applyBundle(data);
    notify('Public holiday added.');
    return data;
}

export async function removeHoliday(id) {
    const { data } = await api.delete(`/holidays/${encodeURIComponent(id)}`);
    applyBundle(data);
    notify('Public holiday removed.', 'warning');
    return data;
}

export async function markRead(ids) {
    const { data } = await api.post('/notifications/read', ids ? { ids } : {});
    applyBundle(data);
}

applyDark();
