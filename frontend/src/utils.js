export const LEAVE_TYPES = [
    { code: 'AL', name: 'Annual Leave', icon: 'palm_tree', desc: 'Earned yearly leave for rest and recreation.', max: 14, note: 'Max 6 consecutive days', color: 'blue' },
    { code: 'MC', name: 'Medical / Sick Leave', icon: 'medical_services', desc: 'Certified by a registered medical practitioner.', max: 14, note: 'MC certificate required', color: 'red' },
    { code: 'PL', name: 'Paternity Leave', icon: 'family_restroom', desc: 'Leave for the birth of a child.', max: 3, note: 'Within 30 days of delivery', color: 'purple' },
    { code: 'ML', name: 'Maternity Leave', icon: 'child_care', desc: 'Statutory maternity leave entitlement.', max: 60, note: 'Consecutive days', color: 'pink' },
    { code: 'CL', name: 'Compassionate Leave', icon: 'favorite', desc: 'Bereavement of an immediate family member.', max: 3, note: 'Supporting document if requested', color: 'teal' },
    { code: 'HL', name: 'Hajj Leave', icon: 'mosque', desc: 'Leave to perform the Hajj pilgrimage.', max: 30, note: 'Once in service', color: 'green' },
    { code: 'EL', name: 'Exam Leave', icon: 'school', desc: 'Approved study and examination leave.', max: 5, note: 'Study plan required', color: 'orange' },
    { code: 'RL', name: 'Replacement Leave', icon: 'event_available', desc: 'Offset for approved work on a rest day.', max: 5, note: 'Substitute required', color: 'cyan' },
    { code: 'UL', name: 'Unpaid Leave', icon: 'money_off', desc: 'Leave without pay for personal matters.', max: 30, note: 'Substitute required', color: 'gray' },
];

export const STATUS_META = {
    DRAFT: { label: 'Draft', tone: 'muted' },
    PENDING: { label: 'Pending', tone: 'warning' },
    CANCELLED: { label: 'Cancelled', tone: 'muted' },
    REJECTED: { label: 'Rejected', tone: 'danger' },
    APPROVED: { label: 'Approved', tone: 'success' },
};

export function typeMeta(code) {
    return LEAVE_TYPES.find((type) => type.code === code) || { code, name: code || 'Leave', icon: 'event', desc: '', color: 'blue', max: 0, note: '' };
}

export function statusMeta(status) {
    return STATUS_META[String(status || '').toUpperCase()] || { label: status || '—', tone: 'muted' };
}

function pad(value) {
    return String(value).padStart(2, '0');
}

function isoFromDate(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function todayISO() {
    return isoFromDate(new Date());
}

export function parseISO(value) {
    if (!value) return null;
    const date = new Date(`${String(value).slice(0, 10)}T00:00:00`);
    return Number.isNaN(date.getTime()) ? null : date;
}

export function formatDate(value, options = { day: '2-digit', month: 'short', year: 'numeric' }) {
    const date = parseISO(value);
    return date ? new Intl.DateTimeFormat('en-MY', options).format(date) : '—';
}

export function formatLongDate(value) {
    return formatDate(value, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

export function isWeekend(value) {
    const date = parseISO(value);
    return date ? [0, 6].includes(date.getDay()) : false;
}

export function holidaySet(holidays) {
    return new Set((holidays || []).map((holiday) => holiday.date));
}

export function isHoliday(value, holidays) {
    return holidaySet(holidays).has(String(value || '').slice(0, 10));
}

export function addDays(value, days) {
    const date = parseISO(value);
    if (!date) return '';
    date.setDate(date.getDate() + days);
    return isoFromDate(date);
}

export function eachDate(start, end) {
    const dates = [];
    let cursor = parseISO(start);
    const last = parseISO(end);
    if (!cursor || !last) return dates;
    while (cursor <= last && dates.length < 400) {
        dates.push(isoFromDate(cursor));
        cursor = addDays(cursor, 1);
    }
    return dates;
}

export function workingDays(start, end, holidays) {
    return eachDate(start, end).filter((date) => !isWeekend(date) && !isHoliday(date, holidays)).length;
}

export function monthMatrix(year, month) {
    const first = new Date(year, month, 1);
    const startOffset = (first.getDay() + 6) % 7;
    const start = new Date(year, month, 1 - startOffset);
    const cells = [];
    for (let index = 0; index < 42; index += 1) {
        const date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + index);
        cells.push({
            iso: isoFromDate(date),
            day: date.getDate(),
            inMonth: date.getMonth() === month,
        });
    }
    return cells;
}

export function roleLabel(role) {
    return {
        boss: 'Owner / Boss',
        hr_admin: 'HR Admin',
        manager: 'Department Manager',
        staff: 'Staff',
        intern: 'Intern',
    }[role] || 'Staff';
}

export function initials(name) {
    return String(name || '?')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');
}

export function sessionOptions() {
    return [
        { code: 'FULL', label: 'Full day' },
        { code: 'AM', label: 'Morning' },
        { code: 'PM', label: 'Afternoon' },
    ];
}
