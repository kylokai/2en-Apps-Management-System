/* core.js — shared state, seeded demo data and helpers for every module. */

export const STATIONS = ['Arkib Negara', 'SPRM Putrajaya', 'HQ Cyberjaya', 'PBM Putrajaya'];
export const STATION_ADDR = {
  'Arkib Negara': 'Arkib Negara Malaysia, Jalan Duta, Kuala Lumpur',
  'SPRM Putrajaya': 'SPRM Putrajaya, Wilayah Persekutuan Putrajaya',
  'HQ Cyberjaya': 'Menara 2EN, Cyberjaya, Selangor',
  'PBM Putrajaya': 'PBM Putrajaya, Wilayah Persekutuan Putrajaya'
};
export const DEPARTMENTS = ['HR', 'DEV', 'QA', 'BA', 'PROJECT'];
export const ROLE_LABELS = {
  boss: 'Boss', manager: 'Department Manager', staff: 'Staff',
  intern: 'Intern', hr_admin: 'HR Admin'
};
export const DEFAULT_BALANCE = { AL: 10, MC: 14, EL: 3, RL: 0, UL: 0, PL: 3, ML: 60, CL: 3, HL: 30 };

/* Fixed demo "today" so the seeded calendar/notifications stay meaningful. */
export const TODAY = new Date(2026, 10, 17);

export const TYPE_INFO = {
  AL: { name: 'Annual Leave', ms: 'Cuti Tahunan', color: '#94A3B8', daysText: '(10d)', substitute: true, statutory: true, notice: 3, negative: false, doc: false, carry: '8 days to 31 Mar', accrual: 'Monthly 1/12', paid: true, countingMode: 'working_day' },
  MC: { name: 'Medical Leave', ms: 'Cuti Sakit', color: '#FF7F6E', daysText: '(14d)', substitute: false, statutory: true, notice: 0, negative: false, doc: true, carry: 'Not carried', accrual: 'Service band', paid: true, countingMode: 'working_day' },
  EL: { name: 'Emergency Leave', ms: 'Cuti Kecemasan', color: '#E14B4B', daysText: '', substitute: false, statutory: false, notice: 0, negative: true, doc: false, carry: 'N/A', accrual: 'Company benefit', paid: true, countingMode: 'working_day' },
  RL: { name: 'Replacement Leave', ms: 'Cuti Ganti', color: '#A855F7', daysText: '', substitute: true, statutory: false, notice: 1, negative: false, doc: false, carry: 'Expire 6 months', accrual: 'PH worked 1:1', paid: true, countingMode: 'working_day' },
  UL: { name: 'Unpaid Leave', ms: 'Cuti Tanpa Gaji', color: '#EF4444', daysText: '', substitute: true, statutory: false, notice: 7, negative: true, doc: false, carry: 'N/A', accrual: 'Discretionary', paid: false, countingMode: 'working_day' },
  PL: { name: 'Paternity Leave', ms: 'Cuti Bapa', color: '#4C8BF5', daysText: '(3d)', substitute: true, statutory: true, notice: 7, negative: false, doc: true, carry: 'N/A', accrual: 'Per birth', paid: true, countingMode: 'working_day' },
  ML: { name: 'Maternity Leave', ms: 'Cuti Bersalin', color: '#9B6DC6', daysText: '(60d)', substitute: true, statutory: true, notice: 30, negative: false, doc: true, carry: 'N/A', accrual: 'Per birth', paid: true, countingMode: 'working_day' },
  CL: { name: 'Compassionate Leave', ms: 'Cuti Ihsan', color: '#D68910', daysText: '(3d)', substitute: false, statutory: false, notice: 0, negative: false, doc: false, carry: 'N/A', accrual: 'Company benefit', paid: true, countingMode: 'working_day' },
  HL: { name: 'Hospital Leave', ms: 'Cuti Hospital', color: '#5D6D7E', daysText: '(30d)', substitute: false, statutory: false, notice: 0, negative: false, doc: true, carry: 'N/A', accrual: 'Company benefit', paid: true, countingMode: 'calendar_day' }
};
TYPE_INFO.UL.displayCode = 'UPL';
TYPE_INFO.UPL = Object.assign({}, TYPE_INFO.UL, { displayCode: 'UPL', alias: true });
TYPE_INFO.UPL_HALF = Object.assign({}, TYPE_INFO.UL, { name: 'Unpaid Leave Halfday', displayCode: 'UPL-HALF', color: '#EC4899', alias: true });
TYPE_INFO.AL_HALF = Object.assign({}, TYPE_INFO.AL, { name: 'Halfday Annual Leave', displayCode: 'AL-HALF', color: '#F97316', alias: true });
TYPE_INFO.CF = Object.assign({}, TYPE_INFO.AL, { name: 'Carry Forward Leave', displayCode: 'CF', color: '#22C55E', alias: true });
TYPE_INFO.IFOS = { name: 'IFOS Helpdesk', ms: 'IFOS Helpdesk', color: '#EAB308', daysText: '', substitute: false, statutory: false, notice: 0, negative: true, doc: false, carry: 'N/A', accrual: 'Helpdesk support', paid: true, displayCode: 'IFOS', alias: true };
export const allCodes = () => Object.keys(TYPE_INFO).filter(c => !TYPE_INFO[c].alias);

export const LEAVE_COLORS = {
  UPL: { label: 'UPL', name: 'Unpaid Leave', bg: '#FEE2E2', border: '#EF4444', text: '#991B1B' },
  UPL_HALF: { label: 'UPL-HALF', name: 'Unpaid Leave Halfday', bg: '#FCE7F3', border: '#EC4899', text: '#9D174D' },
  AL: { label: 'AL', name: 'Annual Leave', bg: '#FFFFFF', border: '#94A3B8', text: '#1E293B' },
  AL_HALF: { label: 'AL-HALF', name: 'Halfday Annual Leave', bg: '#FFEDD5', border: '#F97316', text: '#9A3412' },
  RL: { label: 'RL', name: 'Replacement Leave', bg: '#F3E8FF', border: '#A855F7', text: '#6B21A8' },
  CF: { label: 'CF', name: 'Carry Forward Leave', bg: '#DCFCE7', border: '#22C55E', text: '#166534' },
  IFOS: { label: 'IFOS', name: 'IFOS Helpdesk', bg: '#FEF9C3', border: '#EAB308', text: '#854D0E' }
};
export const LEAVE_COLOR_ORDER = ['UPL', 'UPL_HALF', 'AL', 'AL_HALF', 'RL', 'CF', 'IFOS'];

/* ---------------------------------------------------------------- state */
const APP_USER = window.APP_USER || {};

export const state = {
  user: APP_USER,
  role: APP_USER.role || 'staff',
  me: APP_USER.full_name || '',
  screen: 'dashboard',
  modal: null,
  people: [],
  departments: DEPARTMENTS.slice(),
  positions: [],
  stations: [],
  leaveTypes: [],
  restDays: [0, 6],
  peopleByName: {},
  peopleByStaff: {},
  balances: {},

  draft: { type: 'AL', start: '', end: '', startSession: 'FULL', endSession: 'FULL', reason: '', handover: '', file: null, waived: false, editId: null, approverManager: '' },
  workflow: {
    mode: 'sequential',
    steps: [
      { name: 'Department Manager', role: 'manager', delegate: true },
      { name: 'HR Admin', role: 'hr_admin', delegate: true }
    ],
    scopes: [
      { type: 'Substitute', value: 'AL, RL, UL, PL, ML → cover first' },
      { type: 'Boss approval', value: 'Department manager leave only' },
      { type: 'Department', value: 'All departments' }
    ]
  },
  holidays: [
    { id: 'H1', date: '2026-08-31', name: 'National Day (Merdeka)', source: 'Federal', state: 'All', year: 2026, repl: '—' },
    { id: 'H2', date: '2026-09-16', name: 'Malaysia Day', source: 'Federal', state: 'All', year: 2026, repl: '—' },
    { id: 'H3', date: '2026-11-08', name: 'Deepavali', source: 'State', state: 'SEL, WLY', year: 2026, repl: '—' },
    { id: 'H4', date: '2026-11-28', name: 'Company Closure Day', source: 'Company', state: 'All', year: 2026, repl: '2026-11-30' },
    { id: 'H5', date: '2026-12-25', name: 'Christmas Day', source: 'Federal', state: 'All', year: 2026, repl: '—' },
    { id: 'H6', date: '2027-01-01', name: "New Year's Day", source: 'Federal', state: 'All', year: 2027, repl: '—' }
  ],

  requests: [
    {
      id: 'REQ-2026-0143', owner: 'Aina Najwa', type: 'AL', start: '2026-11-24', end: '2026-11-24',
      ss: 'FULL', es: 'FULL', days: 1, reason: 'Family commitment in Cyberjaya.', handover: 'Arun Kumar',
      file: null, status: 'PENDING', step: 2, submitted: '17 Nov 2026, 09:12', dept: 'DEV',
      steps: [
        { name: 'Substitute · Arun Kumar', role: 'staff', status: 'approved' },
        { name: 'Department Manager · Li Wei Ming', role: 'manager', status: 'pending' },
        { name: 'HR Admin', role: 'hr_admin', status: 'pending' }
      ],
      timeline: [
        { label: 'Submitted', by: 'Aina Najwa', status: 'ok', time: '17 Nov 09:12', note: 'Request created' },
        { label: 'Substitute assigned', by: 'Aina Najwa', status: 'ok', time: '17 Nov 09:12', note: 'Handover to Arun Kumar before approval' }
      ]
    },
    {
      id: 'REQ-2026-0142', owner: 'Li Wei Ming', type: 'AL', start: '2026-11-23', end: '2026-11-24',
      ss: 'FULL', es: 'FULL', days: 2, reason: 'Family event out of town.', handover: 'Aina Najwa',
      file: null, status: 'PENDING', step: 1, submitted: '17 Nov 2026, 09:12', dept: 'DEV',
      steps: [{ name: 'Boss', role: 'boss', status: 'pending' }],
      timeline: [{ label: 'Submitted', by: 'Li Wei Ming', status: 'ok', time: '17 Nov 09:12', note: 'Department manager leave routes to Boss only' }]
    },
    {
      id: 'REQ-2026-0141', owner: 'Siti Aminah', type: 'MC', start: '2026-11-18', end: '2026-11-19',
      ss: 'FULL', es: 'FULL', days: 2, reason: 'Medical check-up and recovery.', handover: 'Mei Ling',
      file: 'MC_1811.pdf', status: 'PENDING', step: 1, submitted: '16 Nov 2026, 16:40', dept: 'HR',
      steps: [{ name: 'Department Manager · Nurul Aini', role: 'manager', status: 'pending' }],
      timeline: [{ label: 'Submitted', by: 'Siti Aminah', status: 'ok', time: '16 Nov 16:40', note: 'HR Admin leave routes to own department manager' }]
    },
    {
      id: 'REQ-2026-0140', owner: 'Ahmad Fauzi', type: 'AL', start: '2026-12-01', end: '2026-12-02',
      ss: 'FULL', es: 'FULL', days: 2, reason: 'Annual holiday.', handover: '—', file: null,
      status: 'PENDING', step: 1, submitted: '15 Nov 2026, 11:05', dept: 'HR',
      steps: [{ name: 'HR Admin (record & finalisation)', role: 'hr_admin', status: 'pending' }],
      timeline: [{ label: 'Submitted', by: 'Ahmad Fauzi', status: 'ok', time: '15 Nov 11:05', note: 'Boss leave sent to HR Admin for finalisation' }]
    },
    {
      id: 'REQ-2026-0138', owner: 'Arun Kumar', type: 'RL', start: '2026-11-10', end: '2026-11-10',
      ss: 'FULL', es: 'FULL', days: 1, reason: 'Replacement for working on Deepavali.', handover: 'Li Wei Ming',
      file: null, status: 'APPROVED', step: 3, submitted: '02 Nov 2026, 10:00', dept: 'DEV',
      steps: [
        { name: 'Substitute · Li Wei Ming', role: 'staff', status: 'approved' },
        { name: 'Department Manager · Li Wei Ming', role: 'manager', status: 'approved' },
        { name: 'HR Admin', role: 'hr_admin', status: 'approved' }
      ],
      timeline: [
        { label: 'Submitted', by: 'Arun Kumar', status: 'ok', time: '02 Nov 10:00', note: 'PH worked on 8 Nov' },
        { label: 'Substitute assigned', by: 'Arun Kumar', status: 'ok', time: '02 Nov 10:00', note: 'Handover to Li Wei Ming' },
        { label: 'Department Manager approved', by: 'Li Wei Ming', status: 'ok', time: '03 Nov 11:20', note: 'RL granted 1:1' },
        { label: 'HR Admin approved', by: 'Siti Aminah', status: 'ok', time: '03 Nov 15:00', note: 'Ledger debited 1 day' }
      ]
    },
    {
      id: 'REQ-2026-0135', owner: 'Aina Najwa', type: 'AL', start: '2026-10-05', end: '2026-10-07',
      ss: 'FULL', es: 'FULL', days: 3, reason: 'Annual holiday.', handover: 'Siti Aminah', file: null,
      status: 'APPROVED', step: 3, submitted: '25 Sep 2026, 14:22', dept: 'DEV',
      steps: [
        { name: 'Substitute · Siti Aminah', role: 'staff', status: 'approved' },
        { name: 'Department Manager · Li Wei Ming', role: 'manager', status: 'approved' },
        { name: 'HR Admin', role: 'hr_admin', status: 'approved' }
      ],
      timeline: [
        { label: 'Submitted', by: 'Aina Najwa', status: 'ok', time: '25 Sep 14:22', note: '—' },
        { label: 'Substitute assigned', by: 'Aina Najwa', status: 'ok', time: '25 Sep 14:22', note: 'Handover to Siti Aminah' },
        { label: 'Department Manager approved', by: 'Li Wei Ming', status: 'ok', time: '26 Sep 09:00', note: 'Approved' },
        { label: 'HR Admin approved', by: 'Siti Aminah', status: 'ok', time: '26 Sep 15:30', note: 'Ledger debited 3 days' }
      ]
    },
    {
      id: 'REQ-2026-0132', owner: 'Aina Najwa', type: 'UL', start: '2026-06-12', end: '2026-06-12',
      ss: 'FULL', es: 'FULL', days: 1, reason: 'Personal matter.', handover: '—', file: null,
      status: 'REJECTED', step: 1, submitted: '11 Jun 2026, 09:40', dept: 'DEV',
      steps: [{ name: 'Department Manager · Li Wei Ming', role: 'manager', status: 'rejected' }],
      timeline: [
        { label: 'Submitted', by: 'Aina Najwa', status: 'ok', time: '11 Jun 09:40', note: '—' },
        { label: 'Department Manager rejected', by: 'Li Wei Ming', status: 'bad', time: '12 Jun 11:20', note: 'Insufficient coverage that week' }
      ]
    },
    {
      id: 'REQ-2026-0130', owner: 'Mei Ling', type: 'UL', start: '2026-09-20', end: '2026-09-20',
      ss: 'FULL', es: 'FULL', days: 1, reason: 'Personal matter.', handover: '—', file: null,
      status: 'REJECTED', step: 1, submitted: '18 Sep 2026, 11:02', dept: 'HR',
      steps: [{ name: 'Department Manager · Nurul Aini', role: 'manager', status: 'rejected' }],
      timeline: [
        { label: 'Submitted', by: 'Mei Ling', status: 'ok', time: '18 Sep 11:02', note: '—' },
        { label: 'Department Manager rejected', by: 'Nurul Aini', status: 'bad', time: '18 Sep 13:40', note: 'Insufficient coverage that week' }
      ]
    }
  ],

  ledger: [
    { date: '2026-11-01', emp: 'Aina Najwa', type: 'AL', txn: 'ACCRUAL', qty: 1, bal: 9, ref: 'JOB-accrue', reason: 'Monthly accrual (1/12 of 12)' },
    { date: '2026-10-26', emp: 'Aina Najwa', type: 'AL', txn: 'DEBIT', qty: -3, bal: 8, ref: 'REQ-2026-0135', reason: 'Approved leave 05–07 Oct' },
    { date: '2026-10-01', emp: 'Aina Najwa', type: 'AL', txn: 'ACCRUAL', qty: 1, bal: 11, ref: 'JOB-accrue', reason: 'Monthly accrual (1/12 of 12)' },
    { date: '2026-04-01', emp: 'Aina Najwa', type: 'AL', txn: 'CARRY_IN', qty: 2, bal: 10, ref: 'JOB-carry', reason: 'Carry forward from 2025, expires 31 Mar 2027' },
    { date: '2026-11-01', emp: 'Li Wei Ming', type: 'AL', txn: 'ACCRUAL', qty: 1, bal: 5, ref: 'JOB-accrue', reason: 'Monthly accrual' },
    { date: '2026-11-10', emp: 'Arun Kumar', type: 'RL', txn: 'DEBIT', qty: -1, bal: 1, ref: 'REQ-2026-0138', reason: 'Approved replacement leave' }
  ],

  leaveTypes: [
    { code: 'AL', name: 'Annual Leave', ent: 10, accrual: 'Monthly 1/12', carry: '8 days → 31 Mar', notice: 3, statutory: true, paid: true, active: true, negative: false, doc: false, substitute: true },
    { code: 'MC', name: 'Medical Leave', ent: 14, accrual: 'Service band', carry: 'Not carried', notice: 0, statutory: true, paid: true, active: true, negative: false, doc: true, substitute: false },
    { code: 'EL', name: 'Emergency Leave', ent: 0, accrual: 'Company benefit', carry: 'N/A', notice: 0, statutory: false, paid: true, active: true, negative: true, doc: false, substitute: false },
    { code: 'RL', name: 'Replacement Leave', ent: 0, accrual: 'PH worked 1:1', carry: 'Expire 6 months', notice: 1, statutory: false, paid: true, active: true, negative: false, doc: false, substitute: true },
    { code: 'UL', name: 'Unpaid Leave', ent: 0, accrual: 'Discretionary', carry: 'N/A', notice: 7, statutory: false, paid: false, active: true, negative: true, doc: false, substitute: true },
    { code: 'PL', name: 'Paternity Leave', ent: 3, accrual: 'Per birth', carry: 'N/A', notice: 7, statutory: true, paid: true, active: true, negative: false, doc: true, substitute: true },
    { code: 'ML', name: 'Maternity Leave', ent: 60, accrual: 'Per birth', carry: 'N/A', notice: 30, statutory: true, paid: true, active: true, negative: false, doc: true, substitute: true },
    { code: 'CL', name: 'Compassionate Leave', ent: 3, accrual: 'Company benefit', carry: 'N/A', notice: 0, statutory: false, paid: true, active: true, negative: false, doc: false, substitute: false },
    { code: 'HL', name: 'Hospital Leave', ent: 30, accrual: 'Company benefit', carry: 'N/A', notice: 0, statutory: false, paid: true, active: true, negative: false, doc: true, substitute: false }
  ],

  notifications: [],
  carry: null, // { from_year, days, used, available } — max 2d, Jan-Mar only
  audit: [
    { time: '18 Nov 08:10', actor: 'HR Admin', action: 'APPROVE', cat: 'LEAVE', entity: 'REQ-2026-0135', detail: 'Final HR approval — AL ledger debited 3 days', ip: '10.2.14.31' },
    { time: '17 Nov 09:12', actor: 'Aina Najwa', action: 'SUBMIT', cat: 'LEAVE', entity: 'REQ-2026-0143', detail: 'Annual Leave 24 Nov submitted; workflow started', ip: '10.2.18.77' },
    { time: '01 Nov 00:05', actor: 'Scheduler', action: 'JOB_ACCRUE', cat: 'POLICY', entity: 'JOB-accrue', detail: 'Monthly AL accrual 1/12 credited to active staff', ip: 'system' }
  ],
  delegation: null,
  payrollExports: [],

  calMonth: new Date(2026, 10, 1), calDept: 'all',
  reqTab: 'new', reqFilter: 'all', reqSearch: '',
  inboxFilter: 'pending', ledgerEmp: '', ledgerQuery: '', ledgerOpen: false, repDept: 'all', repYear: 2026, auditFilter: 'all'
};

/* --------------------------------------------------------------- helpers */
export const $ = id => document.getElementById(id);
export const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
export const ico = (n, cls = '') => '<svg class="ic ' + cls + '"><use href="#i-' + n + '"/></svg>';
/* Email is stored normally but displayed without the @ marker, as requested. */
export const showEmail = email => String(email || '—').replace('@', ' [at] ');
export const fmtDays = n => {
  const num = Number(n);
  if (!Number.isFinite(num)) return '0';
  const rounded = Math.round(num * 10) / 10;
  return String(Object.is(rounded, -0) ? 0 : rounded);
};
export const dayUnit = n => (Number(n) === 1 ? 'day' : 'days');

/* Carry-forward policy: at most 2 days from the previous year, and they can
 * only be consumed by leave starting in January, February or March. */
export const CARRY_MAX = 2;
const round1 = n => Math.round((Number(n) || 0) * 10) / 10;

export function parseCarry(raw) {
  let c = raw;
  if (typeof c === 'string') {
    try { c = JSON.parse(c); } catch (_) { c = {}; }
  }
  if (!c || typeof c !== 'object') c = {};
  const days = Math.max(0, Math.min(CARRY_MAX, Number(c.days) || 0));
  const used = Math.max(0, Number(c.used) || 0);
  const fromYear = Number(c.from_year) || 0;
  return {
    from_year: fromYear,
    days,
    used: round1(used),
    available: round1(Math.max(0, days - used)),
    to_year: fromYear + 1
  };
}

export function carryInfo(start) {
  const c = parseCarry(state.carry);
  const month = start ? Number(String(start).slice(5, 7)) : 0;
  const year = start ? Number(String(start).slice(0, 4)) : 0;
  const applicable = !!(start && c.days > 0 && year === c.to_year && month >= 1 && month <= 3);
  return Object.assign({}, c, { applicable, usable: applicable ? c.available : 0 });
}

export function parseISO(s) {
  if (!s) return null;
  const p = String(s).split('-').map(Number);
  return new Date(p[0], p[1] - 1, p[2]);
}
export function iso(d) {
  return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}
export function fmt(s, opt) {
  if (!s) return '—';
  const d = typeof s === 'string' ? parseISO(s) : s;
  return d.toLocaleDateString('en-GB', opt || { day: '2-digit', month: 'short' });
}
export function normalizeRestDays(value) {
  if (value === null || value === undefined) return [0, 6];
  const src = Array.isArray(value) ? value : [0, 6];
  const out = [];
  src.forEach((d) => { const n = Number(d); if (Number.isInteger(n) && n >= 0 && n <= 6 && !out.includes(n)) out.push(n); });
  out.sort((a, b) => a - b);
  return out;
}
export function restDaysForUser(user) {
  const u = user || state.user || {};
  if (Array.isArray(u.rest_days)) return normalizeRestDays(u.rest_days);
  const station = (state.stations || []).find((item) => item.name === u.station || item.code === u.station_code);
  if (station && Array.isArray(station.rest_days)) return normalizeRestDays(station.rest_days);
  return normalizeRestDays(state.restDays);
}
export function isRestDay(d, restDays) { return normalizeRestDays(restDays || restDaysForUser()).includes(d.getDay()); }
export const isWeekend = d => isRestDay(d);
export const isPH = key => state.holidays.some(h => h.date === key);
export function phName(key) { const h = state.holidays.find(x => x.date === key); return h ? h.name : ''; }
export function countingModeFor(type) {
  const code = String(type || '').toUpperCase();
  const fromState = (state.leaveTypes || []).find((t) => String(t.code).toUpperCase() === code);
  const mode = fromState?.counting_mode || TYPE_INFO[code]?.countingMode || 'working_day';
  return mode === 'calendar_day' ? 'calendar_day' : 'working_day';
}
export function statusTag(s) {
  return '<span class="tag ' + String(s).toLowerCase() + '">' + esc(s.charAt(0) + s.slice(1).toLowerCase()) + '</span>';
}
export function leaveColorKey(value) {
  const r = typeof value === 'string' ? { type: value } : (value || {});
  const code = String(r.type || r.code || r.c || '').toUpperCase();
  const name = String(r.name || (TYPE_INFO[code] && TYPE_INFO[code].name) || '').toLowerCase();
  const sessions = [r.ss, r.start_session, r.startSession, r.es, r.end_session, r.endSession]
    .map(s => String(s || '').toUpperCase());
  const days = Number(r.days);
  const half = (Number.isFinite(days) && days > 0 && days < 1) ||
    sessions.some(s => s === 'AM' || s === 'PM') || /half.?day/.test(name);
  if (half && (/UPL|UNPAID/.test(code) || code === 'UL')) return 'UPL_HALF';
  if (half && (/AL/.test(code) || /annual/.test(name))) return 'AL_HALF';
  if (/UPL.*HALF|HALF.*UPL|UPLH/.test(code)) return 'UPL_HALF';
  if (/AL.*HALF|HALF.*AL|HALFAL/.test(code)) return 'AL_HALF';
  if (code === 'UL' || code === 'UPL' || /unpaid/.test(name)) return 'UPL';
  if (Number(r.carry_days) > 0 || /carry.?forward/.test(name)) return 'CF';
  if (code === 'IFOS' || /ifos|helpdesk/.test(name)) return 'IFOS';
  return code;
}
export function leaveColorInfo(value) {
  const key = leaveColorKey(value);
  if (LEAVE_COLORS[key]) return Object.assign({ key }, LEAVE_COLORS[key]);
  const code = typeof value === 'string' ? value : ((value || {}).type || (value || {}).code || (value || {}).c || '');
  const info = TYPE_INFO[code] || {};
  return {
    key: code,
    label: info.displayCode || code,
    name: info.name || code,
    bg: '#EEF2F4',
    border: info.color || '#94A3B8',
    text: '#1E293B'
  };
}
export function leaveColorStyle(value) {
  const i = leaveColorInfo(value);
  return '--lc-bg:' + i.bg + ';--lc-border:' + i.border + ';--lc-text:' + i.text;
}
export function leaveColorDot(value) {
  const i = leaveColorInfo(value);
  return '<i class="leave-color-dot" data-leave-color="' + esc(i.key) + '" style="' + leaveColorStyle(i.key) + '"></i>';
}
export const leaveTypeLabel = value => leaveColorInfo(value).name;
export const leaveTypeName = value => leaveColorInfo(value).name;
export function leaveColorLegendHtml() {
  return LEAVE_COLOR_ORDER.map(key => {
    const i = LEAVE_COLORS[key];
    return '<span><i class="leave-color-dot" data-leave-color="' + esc(key) + '" style="--lc-border:' + i.border + '"></i>' +
      esc(i.name) + '</span>';
  }).join('');
}
export function typePill(codeOrRequest) {
  const i = leaveColorInfo(codeOrRequest);
  return '<span class="pill leave-color" data-leave-color="' + esc(i.key) + '" style="' + leaveColorStyle(i.key) + '">' +
    esc(i.name) + '</span>';
}
export function initial(n) {
  return String(n).split(' ').map(x => x[0]).slice(0, 2).join('').toUpperCase();
}
export function toast(msg, kind) {
  const el = document.createElement('div');
  el.className = 'toast ' + (kind || '');
  el.innerHTML = (kind === 'ok' ? ico('check') : kind === 'bad' ? ico('x') : ico('info')) + '<span>' + esc(msg) + '</span>';
  $('toastRoot').appendChild(el);
  setTimeout(() => el.remove(), 3600);
}

export function findPerson(name) {
  return state.peopleByName[name] || null;
}
export function findByStaff(staffId) {
  return state.peopleByStaff[staffId] || null;
}
export function isGlobalRole() {
  return state.role === 'boss' || state.role === 'hr_admin';
}
export function deptScope() {
  return isGlobalRole() ? 'all' : (state.user.department_code || 'all');
}
export function actorLabel() {
  if (state.role === 'boss') return 'Boss';
  if (state.role === 'hr_admin') return 'HR Admin';
  if (state.role === 'manager') return 'Department Manager · ' + state.me;
  return state.me;
}
export function applicantHTML(p) {
  if (!p) return '';
  return '<div class="applicant-grid">' +
    '<div><span>Name</span><b>' + esc(p.full_name || p.name) + '</b></div>' +
    '<div><span>Staff ID</span><b>' + esc(p.staff_id) + '</b></div>' +
    '<div><span>Role</span><b>' + esc(p.position_title || p.role) + '</b></div>' +
    '<div><span>Department</span><b>' + esc(p.department_name || p.department) + '</b></div>' +
    '<div><span>Email</span><b>' + esc(showEmail(p.email)) + '</b></div>' +
    '<div><span>Phone Number</span><b>' + esc(p.phone) + '</b></div>' +
    '<div class="full"><span>Address</span><b>' + esc(p.address) + '</b></div>' +
    '<div class="full"><span>Station</span><b>' + esc(p.station) + '</b></div>' +
  '</div>';
}

/* ------------------------------------------------------- day-count engine */
export function computeDays(start, end, ss, es, typeOrOpts) {
  if (!start || !end) return { days: 0, lines: [], ph: 0, rest: 0, we: 0, error: false, countingMode: 'working_day' };
  const sDate = parseISO(start), eDate = parseISO(end);
  if (eDate < sDate) return { days: 0, lines: [], ph: 0, rest: 0, we: 0, error: 'End date must be on or after the start date.', countingMode: 'working_day' };
  const opt = (typeOrOpts && typeof typeOrOpts === 'object') ? typeOrOpts : { type: typeOrOpts };
  const countingMode = opt.countingMode || countingModeFor(opt.type || state.draft?.type || 'AL');
  const restDays = normalizeRestDays(opt.restDays || restDaysForUser(opt.user || state.user));
  let total = 0, ph = 0, rest = 0;
  const lines = [];
  const d = new Date(sDate);
  while (d <= eDate) {
    const key = iso(d);
    const holiday = isPH(key);
    const restDay = countingMode === 'working_day' && isRestDay(d, restDays);
    let weight = 0, kind = 'working', label = '';
    if (holiday) { kind = 'ph'; ph++; label = 'PH - ' + phName(key); }
    else if (restDay) { kind = 'rest'; rest++; label = 'Rest day - not counted'; }
    else if (key === start && key === end) {
      const sameSession = ss === es && ss !== 'FULL';
      weight = sameSession ? 0.5 : 1;
      label = (ss === 'FULL' && es === 'FULL') ? 'Full day' : (ss !== es ? 'AM + PM' : (ss === 'AM' ? 'Morning (0.5)' : 'Afternoon (0.5)'));
    } else if (key === start) { weight = ss === 'FULL' ? 1 : 0.5; label = ss === 'FULL' ? 'Full day' : (ss === 'AM' ? 'Morning only (0.5)' : 'Afternoon only (0.5)'); }
    else if (key === end) { weight = es === 'FULL' ? 1 : 0.5; label = es === 'FULL' ? 'Full day' : (es === 'AM' ? 'Morning only (0.5)' : 'Afternoon only (0.5)'); }
    else { weight = 1; label = 'Full day'; }
    total += weight;
    lines.push({ date: key, label: label, weight: weight, kind: kind });
    d.setDate(d.getDate() + 1);
  }
  return { days: total, lines: lines, ph: ph, rest: rest, we: rest, error: false, countingMode: countingMode };
}
export function workingDaysUntil(start, typeOrOpts) {
  if (!start) return 0;
  const opt = (typeOrOpts && typeof typeOrOpts === 'object') ? typeOrOpts : { type: typeOrOpts };
  const restDays = normalizeRestDays(opt.restDays || restDaysForUser(opt.user || state.user));
  let n = 0;
  const d = new Date(TODAY);
  while (iso(d) < start && n < 400) {
    d.setDate(d.getDate() + 1);
    if (!isRestDay(d, restDays) && !isPH(iso(d))) n++;
  }
  return n;
}
export function overlaps(start, end, excludeId, owner) {
  return state.requests.filter(r =>
    r.id !== excludeId
    && ['PENDING', 'APPROVED'].includes(r.status)
    && (!owner || r.owner === owner)
    && !(r.end < start || r.start > end)
  );
}
export function upcomingPH() {
  const t = iso(TODAY);
  return state.holidays.filter(h => h.date >= t).sort((a, b) => a.date.localeCompare(b.date))[0]
    || { name: 'No upcoming public holiday', date: '', state: 'All' };
}
export function pendingQueue(role) {
  return state.requests.filter(r => {
    if (r.status !== 'PENDING') return false;
    const step = r.steps[r.step - 1];
    if (!step || step.role !== role) return false;
    if (role === 'manager' && !isGlobalRole() && r.dept !== state.user.department_code) return false;
    return true;
  });
}
export function canCancel(r) {
  return !!r && (r.owner === state.me || state.role === 'boss' || state.role === 'hr_admin');
}
export function delegationActive() {
  const d = state.delegation;
  return d && iso(TODAY) >= d.from && iso(TODAY) <= d.until ? d : null;
}
export function audit(action, cat, entity, detail) {
  state.audit.unshift({ time: '18 Nov 10:30', actor: actorLabel(), action: action, cat: cat, entity: entity, detail: detail, ip: '10.2.18.77' });
}

/* ------------------------------------------------------------------ modal */
export function openModal(html, wide) {
  $('modalRoot').innerHTML = '<div class="backdrop" data-action="close-modal"></div><div class="modal ' + (wide ? 'wide' : '') + '">' + html + '</div>';
  document.body.classList.add('no-scroll');
}
export function closeModal() {
  $('modalRoot').innerHTML = '';
  document.body.classList.remove('no-scroll');
}
export function modalHead(title, showX = true) {
  return '<div class="modal-head"><h3>' + esc(title) + '</h3>' +
    (showX ? '<button class="icon-btn" data-action="close-modal">' + ico('x') + '</button>' : '') + '</div>';
}

/* --------------------------------------------------------- data hydration */
export function hydrate(data) {
  if (data.user) {
    state.user = data.user;
    state.me = data.user.full_name || state.me;
    state.role = data.user.role || state.role;
    state.carry = parseCarry(data.user.carry_json);
  }
  state.stations = Array.isArray(data.stations) ? data.stations : state.stations;
  state.leaveTypes = Array.isArray(data.leave_types) ? data.leave_types : state.leaveTypes;
  const station = (state.stations || []).find((item) => item.name === (state.user||{}).station || item.code === (state.user||{}).station_code);
  state.restDays = normalizeRestDays((station && station.rest_days) || (state.user||{}).rest_days || state.restDays || [0, 6]);
  if (state.user) state.user.rest_days = state.restDays;
  (state.leaveTypes || []).forEach((t) => {
    const code = String(t.code || '').toUpperCase();
    if (!code || !TYPE_INFO[code]) return;
    TYPE_INFO[code].countingMode = t.counting_mode || TYPE_INFO[code].countingMode || 'working_day';
    if (t.name) TYPE_INFO[code].name = t.name;
    if (typeof t.requires_substitute === 'boolean') TYPE_INFO[code].substitute = t.requires_substitute;
  });
  if (Array.isArray(data.people)) {
    state.people = data.people;
    state.peopleByName = {};
    state.peopleByStaff = {};
    data.people.forEach(p => {
      state.peopleByName[p.full_name] = p;
      state.peopleByStaff[p.staff_id] = p;
      const balance = typeof p.balance_json === 'string'
        ? JSON.parse(p.balance_json || '{}')
        : (p.balance_json || {});
      state.balances[p.full_name] = Object.assign({}, DEFAULT_BALANCE, balance);
    });
    state.ledgerEmp = state.ledgerEmp || state.me;
    state.ledgerQuery = state.ledgerEmp;
  }
  if (Array.isArray(data.departments) && data.departments.length) {
    state.departments = data.departments.map(d => d.code);
  }
  if (Array.isArray(data.positions)) state.positions = data.positions;
  if (Array.isArray(data.holidays)) state.holidays = data.holidays;
  if (Array.isArray(data.notifications)) state.notifications = data.notifications;

  // MySQL is the source of truth. Fall back to the seeded demo requests only
  // when the API cannot supply a request list.
  if (Array.isArray(data.requests)) {
    state.requests = data.requests.map(r =>
      Object.assign({}, r, { applicant: r.applicant || state.peopleByName[r.owner] || null })
    );
  } else {
    state.requests.forEach(r => { if (!r.applicant) r.applicant = state.peopleByName[r.owner] || null; });
  }
  state.calDept = deptScope();
  state.repDept = deptScope();
}
