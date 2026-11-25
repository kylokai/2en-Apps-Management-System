import api from '../services/api.js';
import { leaveHeaders } from './session.js';
import { state, hydrate, TYPE_INFO, fmt, fmtDays, findPerson } from './core.js';

function ok(data) {
    return { ...(data || {}), ok: data?.ok !== false };
}

function fail(error) {
    if (error.response?.status === 401) {
        window.dispatchEvent(new CustomEvent('leave:unauthorized'));
    }
    throw new Error(error.response?.data?.message || error.message || 'Unable to reach the server.');
}

export async function apiRequest(action, payload) {
    try {
        switch (action) {
            case 'bootstrap':
                return ok((await api.get('/leave/bootstrap', { headers: leaveHeaders() })).data);
            case 'leave/list':
                return ok((await api.get('/leave/requests', { headers: leaveHeaders() })).data);
            case 'leave/submit':
                return ok((await api.post('/leave/requests', payload, { headers: leaveHeaders() })).data);
            case 'leave/decide':
                return ok((await api.post(`/leave/requests/${encodeURIComponent(payload.id)}/decide`, {
                    decision: payload.decision,
                    remark: payload.remark || '',
                }, { headers: leaveHeaders() })).data);
            case 'leave/cancel':
                return ok((await api.post(`/leave/requests/${encodeURIComponent(payload.id)}/cancel`, {
                    reason: payload.reason,
                }, { headers: leaveHeaders() })).data);
            case 'holiday/add':
                return ok((await api.post('/holidays', payload, { headers: leaveHeaders() })).data);
            case 'holiday/delete':
                return ok((await api.delete(`/holidays/${encodeURIComponent(payload.id)}`, { headers: leaveHeaders() })).data);
            case 'notifications':
            case 'notifications/list':
                return ok((await api.get('/notifications', { headers: leaveHeaders() })).data);
            case 'notifications/read':
                return ok((await api.post('/notifications/read', payload?.ids ? { ids: payload.ids } : {}, { headers: leaveHeaders() })).data);
            case 'notify':
                return ok({ notifications: state.notifications, unread: state.notifications.filter((item) => !item.is_read).length });
            default:
                throw new Error('Unknown action: ' + action);
        }
    } catch (error) {
        return fail(error);
    }
}

export function updateNotifDot() {
    const dot = document.querySelector('.icon-btn .red-dot');
    if (dot) dot.style.display = (state.notifications || []).some((item) => !item.is_read) ? '' : 'none';
}

export async function notifyDb(payload) {
    try {
        const data = await apiRequest('notify', payload);
        state.notifications = Array.isArray(data.notifications) ? data.notifications : state.notifications;
        updateNotifDot();
    } catch (err) {
        console.warn('Could not save notification.', err);
    }
}

export async function markNotifReadDb() {
    try {
        const data = await apiRequest('notifications/read', {});
        state.notifications = Array.isArray(data.notifications) ? data.notifications : state.notifications;
        updateNotifDot();
    } catch (err) {
        console.warn('Could not mark notifications as read.', err);
    }
}

export async function markAllNotificationsRead() {
    state.notifications.forEach((item) => { item.is_read = 1; });
    updateNotifDot();
    await markNotifReadDb();
}

function personForRole(role, dept) {
    return state.people.find((person) => person.role === role && (!dept || person.department_code === dept)) || null;
}

function recipientForStep(req) {
    const step = req.steps && req.steps[req.step - 1];
    if (!step) return '';
    if (step.role === 'staff') {
        const name = String(step.name || '').split('·').pop().trim();
        return (state.people.find((person) => person.full_name === name) || {}).staff_id || '';
    }
    if (step.role === 'manager') {
        const applicant = req.applicant || findPerson(req.owner);
        return (applicant && applicant.manager_staff_id)
            || (personForRole('manager', (applicant && applicant.department_code) || req.dept) || {}).staff_id
            || '';
    }
    return (personForRole(step.role) || {}).staff_id || '';
}

export function notifyCurrentStep(req, title, body) {
    const to = recipientForStep(req);
    if (!to) return;
    notifyDb({
        to,
        category: 'new_request',
        title,
        body,
        reference: req.id,
        screen: 'inbox',
    });
}

export function notifyNewRequest(req) {
    const days = fmtDays(req.days);
    notifyCurrentStep(req, 'New approval request',
        `${req.owner} applied for ${TYPE_INFO[req.type].name} (${days}${req.days === 1 ? ' day' : ' days'}).`);
}

export function notifyDecision(req, decision, actor) {
    const applicant = req.applicant || findPerson(req.owner);
    if (!applicant || !applicant.staff_id) return;
    notifyDb({
        to: applicant.staff_id,
        category: decision === 'approved' ? 'decision_approved' : 'decision_rejected',
        title: decision === 'approved' ? 'Leave approved' : 'Leave rejected',
        body: `Your ${TYPE_INFO[req.type].name} (${fmt(req.start)} - ${fmt(req.end)}) was ${decision} by ${actor}.`,
        reference: req.id,
        screen: 'requests',
    });
}

export function notifyClarification(req, actor, remark) {
    const applicant = req.applicant || findPerson(req.owner);
    if (!applicant || !applicant.staff_id) return;
    notifyDb({
        to: applicant.staff_id,
        category: 'decision_clarify',
        title: 'Clarification requested',
        body: `${actor} asked about your ${TYPE_INFO[req.type].name} request: ${remark || 'Please review.'}`,
        reference: req.id,
        screen: 'requests',
    });
}

export async function listLeaveRequests() {
    return apiRequest('leave/list');
}

export async function submitLeaveRequest(payload) {
    return apiRequest('leave/submit', payload);
}

export async function decideLeaveRequest(payload) {
    return apiRequest('leave/decide', payload);
}

export async function cancelLeaveRequest(payload) {
    return apiRequest('leave/cancel', payload);
}

export async function addHolidayRequest(payload) {
    return apiRequest('holiday/add', payload);
}

export async function deleteHolidayRequest(id) {
    return apiRequest('holiday/delete', { id });
}

export function hydrateApi(data) {
    hydrate(data);
    return data;
}
