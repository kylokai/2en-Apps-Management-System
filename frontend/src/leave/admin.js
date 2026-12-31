/* admin.js — policy, workflow, holidays, ledger, reports and audit screens. */

import {
  state, $, esc, ico, TYPE_INFO, ROLE_LABELS, allCodes, fmt, fmtDays, iso, TODAY,
  typePill, leaveColorDot, leaveTypeName, toast, audit, openModal, closeModal, modalHead, deptScope,
  hydrate, carryInfo, CARRY_MAX
} from './core.js';
import { renderAll } from './router.js';
import { addHolidayRequest, deleteHolidayRequest } from './api.js';

/* ============================================================
   Leave types (UC-07)
   ============================================================ */
export function renderLeaveTypes() {
  const count = $('ltCount');
  if (!count) return;
  count.textContent = state.leaveTypes.length + ' types configured';
  $('leaveTypesBody').innerHTML = state.leaveTypes.map(t =>
    '<tr><td><b>' + t.code + '</b> ' + leaveColorDot(t.code) + '</td><td>' + esc(t.name) + '</td><td>' + fmtDays(t.ent) + ' days</td><td class="muted">' + esc(t.accrual) + '</td>' +
    '<td class="muted">' + esc(t.carry) + '</td><td>' + fmtDays(t.notice) + 'd</td>' +
    '<td>' + (t.statutory ? '<span class="tag statutory">Act 265</span>' : '<span class="tag policy">Policy</span>') + ' ' +
    (t.paid ? '<span class="tag yes">Paid</span>' : '<span class="tag no">Unpaid</span>') + '</td>' +
    '<td><label class="switch"><input type="checkbox" ' + (t.active ? 'checked' : '') + ' data-action="lt-toggle" data-code="' + t.code + '"><i></i></label></td>' +
    '<td><button class="btn ghost sm" data-action="lt-edit" data-code="' + t.code + '">Edit</button></td></tr>'
  ).join('');
}

export function editLeaveType(code) {
  const t = state.leaveTypes.find(x => x.code === code);
  if (!t) return;
  openModal(modalHead('Edit leave type · ' + t.code) + '<div class="modal-body">' +
    '<div class="field-row"><div class="field"><label>Name</label><input id="ltName" value="' + esc(t.name) + '"></div>' +
    '<div class="field"><label>Code</label><input value="' + esc(t.code) + '" disabled></div></div>' +
    '<div class="field-row"><div class="field"><label>Annual entitlement (days)</label><input type="number" step="0.5" id="ltEnt" value="' + t.ent + '"></div>' +
    '<div class="field"><label>Minimum notice (working days)</label><input type="number" id="ltNotice" value="' + t.notice + '"></div></div>' +
    '<div class="field-row"><div class="field"><label>Accrual method</label><select id="ltAccrual">' +
    ['Monthly 1/12', 'Service band', 'Per birth', 'PH worked 1:1', 'Discretionary', 'Company benefit'].map(o =>
      '<option ' + (o === t.accrual ? 'selected' : '') + '>' + o + '</option>').join('') + '</select></div>' +
    '<div class="field"><label>Carry forward</label><input id="ltCarry" value="' + esc(t.carry) + '"></div></div>' +
    '<div class="field-row"><div class="field"><label>Allow negative balance</label><select id="ltNeg">' +
    '<option value="no" ' + (!t.negative ? 'selected' : '') + '>No</option><option value="yes" ' + (t.negative ? 'selected' : '') + '>Yes</option></select></div>' +
    '<div class="field"><label>Requires document</label><select id="ltDoc">' +
    '<option value="no" ' + (!t.doc ? 'selected' : '') + '>No</option><option value="yes" ' + (t.doc ? 'selected' : '') + '>Yes</option></select></div></div>' +
    '<div class="notice">' + ico('info') + '<div>Statutory minimum for <b>' + t.code + '</b> cannot be reduced. The engine applies max(company, statutory).</div></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Cancel</button>' +
    '<button class="btn primary" data-action="lt-save" data-code="' + code + '">Save changes</button></div>');
}

export function saveLeaveType(code) {
  const t = state.leaveTypes.find(x => x.code === code);
  if (!t) return;
  t.name = $('ltName').value.trim() || t.name;
  t.ent = Number($('ltEnt').value) || 0;
  t.notice = Number($('ltNotice').value) || 0;
  t.accrual = $('ltAccrual').value;
  t.carry = $('ltCarry').value.trim();
  t.negative = $('ltNeg').value === 'yes';
  t.doc = $('ltDoc').value === 'yes';

  Object.assign(TYPE_INFO[code], {
    name: t.name, notice: t.notice, negative: t.negative, doc: t.doc,
    accrual: t.accrual, carry: t.carry
  });
  audit('POLICY_UPDATE', 'POLICY', 'leave_types/' + code,
    'Entitlement ' + fmtDays(t.ent) + 'd · notice ' + fmtDays(t.notice) + 'd · carry ' + (t.carry || 'none'));
  closeModal(); renderAll(); toast(code + ' policy updated', 'ok');
}

export function addLeaveType() {
  openModal(modalHead('New leave type') + '<div class="modal-body">' +
    '<div class="field-row"><div class="field"><label>Code</label><input id="ntCode" placeholder="e.g. COMP" maxlength="6"></div>' +
    '<div class="field"><label>Name</label><input id="ntName" placeholder="Compassionate Leave"></div></div>' +
    '<div class="field-row"><div class="field"><label>Entitlement (days)</label><input type="number" step="0.5" id="ntEnt" value="0"></div>' +
    '<div class="field"><label>Notice (days)</label><input type="number" id="ntNotice" value="0"></div></div>' +
    '<div class="field"><label>Accrual method</label><select id="ntAccrual"><option>Manual</option><option>Monthly 1/12</option><option>Company benefit</option></select></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Cancel</button>' +
    '<button class="btn primary" data-action="nt-save">Create</button></div>');
}

export function createLeaveType() {
  const code = $('ntCode').value.trim().toUpperCase();
  const name = $('ntName').value.trim();
  const ent = Number($('ntEnt').value) || 0;
  const notice = Number($('ntNotice').value) || 0;
  const accrual = $('ntAccrual').value;
  if (!code || !name) { toast('Code and name are required.', 'bad'); return; }
  if (state.leaveTypes.some(t => t.code === code)) { toast('Code already exists.', 'bad'); return; }

  state.leaveTypes.push({
    code, name, ent, accrual, carry: 'N/A', notice, statutory: false, paid: true,
    active: true, negative: false, doc: false, substitute: false
  });
  TYPE_INFO[code] = {
    name, ms: name, color: '#60757E', daysText: '', substitute: false, statutory: false,
    notice, negative: false, doc: false, carry: 'N/A', accrual, paid: true
  };
  if (!state.balances[state.me]) state.balances[state.me] = {};
  state.balances[state.me][code] = ent;
  audit('POLICY_CREATE', 'POLICY', 'leave_types/' + code, 'New leave type created · ' + name);
  closeModal(); renderAll(); toast(code + ' created', 'ok');
}

/* ============================================================
   Workflow builder (UC-08)
   ============================================================ */
export function renderWorkflow() {
  const modeSeq = $('modeSeq');
  if (!modeSeq) return;
  const w = state.workflow;
  modeSeq.className = 'btn ' + (w.mode === 'sequential' ? 'primary' : 'ghost');
  $('modePar').className = 'btn ' + (w.mode === 'parallel' ? 'primary' : 'ghost');
  $('modeHint').textContent = w.mode === 'sequential'
    ? 'Each approver acts in order; the next step unlocks after approval.'
    : 'All approvers are notified at once; the first decision finalises the step.';
  $('wfSteps').innerHTML = w.steps.map((s, i) =>
    (i > 0 ? '<span class="arrow">' + (w.mode === 'sequential' ? '→' : '+') + '</span>' : '') +
    '<div class="step"><button class="x" data-action="wf-remove" data-i="' + i + '">' + ico('x', 'sm') + '</button>' +
    '<div class="sn">STEP ' + (i + 1) + '</div><b>' + esc(s.name) + '</b><span class="sr">' +
    esc(ROLE_LABELS[s.role] || s.role) + (s.delegate ? ' · delegation allowed' : '') + '</span></div>'
  ).join('');
  $('wfScopes').innerHTML = w.scopes.map((s, i) =>
    '<div class="scope-row"><span class="pill">' + esc(s.type) + '</span><span class="grow" style="flex:1;font-size:12.5px">' + esc(s.value) + '</span>' +
    '<button class="btn ghost sm" data-action="scope-remove" data-i="' + i + '">Remove</button></div>').join('');
}

export function addStep() {
  state.workflow.steps.push({ name: 'HR Admin', role: 'hr_admin', delegate: true });
  renderWorkflow(); toast('Step added');
}

export function scopeModal() {
  openModal(modalHead('Add scope rule') + '<div class="modal-body">' +
    '<div class="field"><label>Scope type</label><select id="scType"><option>Employee</option><option>Group / Department</option><option>Leave type</option><option>Company</option></select></div>' +
    '<div class="field"><label>Value</label><input id="scValue" placeholder="e.g. DEV or AL, RL"></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Cancel</button>' +
    '<button class="btn primary" data-action="scope-save">Add rule</button></div>');
}

export function saveWorkflow() {
  audit('POLICY_UPDATE', 'POLICY', 'workflow/standard', 'Workflow saved · ' + state.workflow.mode + ' mode');
  toast('Workflow saved · ' + state.workflow.mode + ' mode', 'ok');
}

/* ============================================================
   Holidays (UC-09)
   ============================================================ */
export function renderHolidays() {
  const year = $('holYear');
  if (!year) return;
  const st = $('holState').value;
  const list = state.holidays.filter(h => h.year === Number(year.value) && (st === 'all' || h.state === 'All' || h.state.includes(st)))
    .sort((a, b) => a.date.localeCompare(b.date));
  $('holCount').textContent = list.length + ' holidays';
  $('holidaysBody').innerHTML = list.length ? list.map(h =>
    '<tr><td><b>' + fmt(h.date, { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + '</b></td><td>' + esc(h.name) + '</td>' +
    '<td><span class="tag ' + (h.source === 'Federal' ? 'statutory' : h.source === 'State' ? 'policy' : 'completed') + '">' + h.source + '</span></td><td>' + esc(h.state) + '</td>' +
    '<td>' + (h.repl === '—' ? '<span class="muted">—</span>' : '<span class="tag pending">' + fmt(h.repl) + '</span>') + '</td>' +
    '<td><button class="btn ghost sm" data-action="hol-delete" data-id="' + h.id + '">Remove</button></td></tr>'
  ).join('') : '<tr><td colspan="6"><div class="empty">No holidays for this filter.</div></td></tr>';
}

export function addHoliday() {
  openModal(modalHead('Add public holiday') + '<div class="modal-body">' +
    '<div class="field"><label>Holiday name</label><input id="nhName" placeholder="e.g. Thaipusam"></div>' +
    '<div class="field-row"><div class="field"><label>Date</label><input type="date" id="nhDate" value="2026-12-01"></div>' +
    '<div class="field"><label>Source</label><select id="nhSource"><option>Federal</option><option>State</option><option>Company</option></select></div></div>' +
    '<div class="field-row"><div class="field"><label>State</label><select id="nhState"><option>All</option><option>SEL</option><option>WLY</option><option>JHR</option></select></div>' +
    '<div class="field"><label>Replacement date</label><input id="nhRepl" placeholder="YYYY-MM-DD or —" value="—"></div></div>' +
    '<div class="notice warn">' + ico('alert') + '<div>Public holidays affect day-counting: a PH inside an AL range is not deducted, and a PH worked creates Replacement Leave 1:1.</div></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Cancel</button>' +
    '<button class="btn primary" data-action="nh-save">Add holiday</button></div>');
}

export async function saveHoliday() {
  const name = $('nhName').value.trim();
  const date = $('nhDate').value;
  if (!name || !date) { toast('Holiday name and date are required.', 'bad'); return; }
  try {
    const data = await addHolidayRequest({
      name, date,
      source: $('nhSource').value,
      state: $('nhState').value,
      repl: ($('nhRepl').value || '-').trim() || '-'
    });
    hydrate(data);
    closeModal();
    renderAll();
    toast('Holiday saved - date disabled and other staff notified', 'ok');
  } catch (err) {
    toast('Could not add holiday: ' + (err.message || 'Unknown error'), 'bad');
  }
}

export async function removeHoliday(id) {
  try {
    hydrate(await deleteHolidayRequest(id));
    closeModal();
    renderAll();
    toast('Holiday removed from the calendar');
  } catch (err) {
    toast('Could not remove holiday: ' + (err.message || 'Unknown error'), 'bad');
  }
}

/* ============================================================
   Ledger (UC-10 / UC-11)
   ============================================================ */
export function renderCarry() {
  const card = $('carryCard');
  if (!card) return;
  const c = carryInfo(null);
  card.innerHTML = '<div class="card-head"><h3>Carry-forward leave</h3><span class="pill soft-accent">Max ' + CARRY_MAX + ' days · Jan–Mar</span></div>' +
    '<div class="detail-grid">' +
    '<div><span>Carried from</span><b>' + (c.from_year || '—') + '</b></div>' +
    '<div><span>Allowance</span><b>' + fmtDays(c.days) + ' day(s)</b></div>' +
    '<div><span>Used</span><b>' + fmtDays(c.used) + ' day(s)</b></div>' +
    '<div><span>Available</span><b>' + fmtDays(c.available) + ' day(s)</b></div>' +
    '<div><span>Usable window</span><b>01 Jan ' + c.to_year + ' – 31 Mar ' + c.to_year + '</b></div>' +
    '<div><span>Expires</span><b>31 Mar ' + c.to_year + '</b></div></div>' +
    '<div class="notice warn mt16">' + ico('alert') + '<div>Only <b>' + CARRY_MAX + ' days</b> from the previous year can be carried. They may be used only for leave starting between <b>1 January and 31 March</b>; any unused days are gone after that.</div></div>';
}

export function renderLedger() {
  const input = $('ledgerEmp');
  if (!input) return;
  renderCarry();

  const allEmployees = Object.keys(state.balances).sort();
  const active = state.ledgerEmp;
  const q = String(state.ledgerQuery || '').trim().toLowerCase();
  const matched = q ? allEmployees.filter(n => n.toLowerCase().includes(q)) : allEmployees;

  if (document.activeElement !== input) {
    input.value = active;
    state.ledgerQuery = active;
  }

  const combo = input.closest('.emp-combo');
  if (combo) combo.classList.toggle('has-value', !!input.value);
  input.setAttribute('aria-expanded', state.ledgerOpen ? 'true' : 'false');

  const list = $('ledgerEmpList');
  if (list) {
    if (state.ledgerOpen) {
      list.hidden = false;
      list.innerHTML = matched.length
        ? matched.map(n => '<button type="button" role="option" aria-selected="' + (n === active) +
            '" class="emp-option' + (n === active ? ' on' : '') + '" data-action="ledger-pick" data-emp="' + esc(n) + '">' + esc(n) + '</button>').join('')
        : '<div class="emp-empty">No matching staff found</div>';
    } else {
      list.hidden = true;
      list.innerHTML = '';
    }
  }

  const b = state.balances[active] || {};
  $('ledgerBalances').innerHTML = allCodes().map(c =>
    '<div class="card balance-card"><div class="code">' + c + '</div><div class="name">' + esc(TYPE_INFO[c].name) +
    '</div><div class="num">' + fmtDays(b[c] || 0) + '<small> days</small></div></div>').join('');

  const tx = state.ledger.filter(x => x.emp === state.ledgerEmp).sort((a, b2) => b2.date.localeCompare(a.date));
  $('ledgerCount').textContent = tx.length + ' transactions · append-only';
  $('ledgerBody').innerHTML = tx.length ? tx.map(t => {
    const sign = t.qty > 0 ? '+' : '';
    const cls = t.qty > 0 ? 'tag approved' : 'tag rejected';
      return '<tr><td class="muted">' + fmt(t.date, { day: '2-digit', month: 'short', year: 'numeric' }) + '</td>' +
        '<td><span class="tag ' + (t.txn === 'ACCRUAL' ? 'completed' : t.txn === 'DEBIT' ? 'rejected' : t.txn === 'REVERSAL' ? 'pending' : 'approved') + '">' + t.txn + '</span></td>' +
        '<td>' + esc(leaveTypeName(t.type)) + '</td><td><span class="' + cls + '" style="padding:2px 7px;border-radius:6px">' + sign + t.qty + '</span></td>' +
        '<td><b>' + t.bal + '</b></td><td class="muted">' + esc(t.ref) + '</td><td class="muted">' + esc(t.reason) + '</td></tr>';
  }).join('') : '<tr><td colspan="7"><div class="empty">No transactions for this employee.</div></td></tr>';
}

export function adjustModal() {
  openModal(modalHead('Adjust leave balance') + '<div class="modal-body">' +
    '<div class="notice">' + ico('ledger') + '<div>Adjustments post an <b>ADJUSTMENT</b> entry to the append-only ledger. A reason and HR approver are mandatory (audit trail).</div></div>' +
    '<div class="field-row mt16"><div class="field"><label>Employee</label><input value="' + esc(state.ledgerEmp) + '" disabled></div>' +
    '<div class="field"><label>Leave type</label><select id="adType">' + allCodes().map(c => '<option>' + c + '</option>').join('') + '</select></div></div>' +
    '<div class="field-row"><div class="field"><label>Quantity (+ credit / − debit)</label><input type="number" step="0.5" id="adQty" value="1"></div>' +
    '<div class="field"><label>Effective date</label><input type="date" id="adDate" value="' + iso(TODAY) + '"></div></div>' +
    '<div class="field"><label>Reason *</label><textarea id="adReason" style="min-height:60px" placeholder="e.g. Policy correction — carry forward error"></textarea></div>' +
    '<div class="field"><label>Approved by</label><select id="adBy"><option>HR Admin</option><option>Department Manager</option></select></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Cancel</button>' +
    '<button class="btn primary" data-action="ad-save">Post adjustment</button></div>');
}

export function postAdjustment() {
  const qty = Number($('adQty').value);
  const reason = $('adReason').value.trim();
  if (!qty) { toast('Quantity must not be zero.', 'bad'); return; }
  if (!reason) { toast('Reason is mandatory.', 'bad'); return; }
  const type = $('adType').value, emp = state.ledgerEmp;
  if (!state.balances[emp]) state.balances[emp] = {};
  state.balances[emp][type] = (state.balances[emp][type] || 0) + qty;
  const ref = 'ADJ-' + Date.now().toString().slice(-6);
  state.ledger.unshift({
    date: $('adDate').value, emp, type, txn: 'ADJUSTMENT', qty,
    bal: state.balances[emp][type], ref, reason: reason + ' (approved by ' + $('adBy').value + ')'
  });
  audit('ADJUST', 'POLICY', ref, emp + ' · ' + type + ' ' + (qty > 0 ? '+' : '') + qty + ' days · ' + reason);
  closeModal(); renderAll(); toast('Adjustment posted to ledger', 'ok');
}

/* ============================================================
   Reports (UC-12 / UC-13)
   ============================================================ */
function deptOf(name, fallback) {
  const p = state.peopleByName[name];
  return (p && p.department_code) || fallback || '';
}

export function renderReports() {
  const yearEl = $('repYear');
  if (!yearEl) return;
  const year = Number(yearEl.value);
  const dept = state.repDept || deptScope();
  const all = state.requests.filter(r => {
    if (parseISOYear(r.start) !== year) return false;
    return dept === 'all' || deptOf(r.owner, r.dept) === dept;
  });
  const employees = Object.keys(state.balances).filter(n => dept === 'all' || deptOf(n) === dept);
  const approved = all.filter(r => r.status === 'APPROVED');
  const pending = all.filter(r => r.status === 'PENDING');
  const liability = employees.reduce((a, n) => a + ((state.balances[n] || {}).AL || 0), 0);
  const last = state.payrollExports[0];
  $('repPayroll').innerHTML = '<div class="notice ' + (last ? '' : 'warn') + '" style="margin-bottom:16px">' + ico('ledger') + '<div>' +
    (last ? '<b>Last payroll export:</b> ' + esc(last.period) + ' · ' + last.records + ' record(s) · ' + last.days + ' days · ' + esc(last.time) + ' by ' + esc(last.by)
      : '<b>No payroll export yet.</b> Approved leave is exported at the <b>25th cut-off</b>; unpaid leave is passed as a flag, not a salary deduction.') + '</div></div>';

  const kpis = [['', 'list', all.length, 'Total requests'], ['g', 'check', approved.length, 'Approved'],
    ['y', 'clock', pending.length, 'Pending'], ['c', 'ledger', liability, 'AL liability (days)']];
  $('repKpis').innerHTML = kpis.map(k =>
    '<div class="card kpi"><div class="stat"><div class="ico ' + k[0] + '">' + ico(k[1]) +
    '</div><div><b>' + k[2] + '</b><span>' + k[3] + '</span></div></div></div>').join('');

  const byType = Object.keys(TYPE_INFO).map(c => {
    const rs = all.filter(r => r.type === c);
    return { c, days: rs.reduce((a, r) => a + r.days, 0), n: rs.length, ap: rs.filter(r => r.status === 'APPROVED').length, pe: rs.filter(r => r.status === 'PENDING').length };
  }).filter(x => x.n > 0);
  const max = Math.max(1, ...byType.map(x => x.days));
  $('repChart').innerHTML = byType.map((x, i) =>
    '<div class="col"><span class="vl">' + x.days + '</span><div class="bar-v ' + (i % 2 ? 'alt' : '') +
    '" style="height:' + Math.max(3, x.days / max * 130) + 'px"></div><span class="lb">' + x.c + '</span></div>').join('')
    || '<div class="empty">No data for this filter</div>';

  $('repLiability').innerHTML = allCodes().map(c => {
    const vals = employees.map(n => (state.balances[n] || {})[c] || 0);
    const sum = vals.reduce((a, b) => a + b, 0);
    const avg = vals.length ? Math.round(sum / vals.length * 10) / 10 : 0;
    return '<div class="sum-line" style="padding:9px 0;border-bottom:1px solid var(--line)"><span><b>' + c + '</b> · ' +
      esc(TYPE_INFO[c].name) + '</span><b>' + fmtDays(sum) + ' days <span class="muted tiny">(avg ' + avg + ')</span></b></div>';
  }).join('') + '<div class="notice mt16">' + ico('down') + '<div>Liability excludes carried-forward days expiring 31 Mar. Recalculate after the annual carry-forward job.</div></div>';

  $('repBody').innerHTML = byType.map(x =>
    '<tr><td>' + typePill(x.c) + '</td><td>' + x.n + '</td><td><b>' + fmtDays(x.days) + '</b></td><td>' + x.ap + '</td><td>' + x.pe + '</td></tr>'
  ).join('') || '<tr><td colspan="5"><div class="empty">No data for this filter.</div></td></tr>';
}

function parseISOYear(value) {
  return Number(String(value || '').slice(0, 4)) || 0;
}

export function payrollExportModal() {
  const approved = state.requests.filter(r => r.status === 'APPROVED');
  openModal(modalHead('Payroll cut-off export · November 2026') + '<div class="modal-body">' +
    '<div class="notice">' + ico('ledger') + '<div>Snapshot of approved leave at the <b>25th cut-off</b>. Unpaid leave is exported as a flag; no salary deduction is calculated here.</div></div>' +
    '<div class="detail-grid mt16"><div><span>Period</span><b>2026-11</b></div><div><span>Cut-off</span><b>25 Nov 2026, 17:00</b></div>' +
    '<div><span>Approved records</span><b>' + approved.length + '</b></div><div><span>Approved days</span><b>' + fmtDays(approved.reduce((a, r) => a + r.days, 0)) + '</b></div>' +
    '<div><span>Unpaid leave flags</span><b>' + approved.filter(r => r.type === 'UL').length + '</b></div>' +
    '<div><span>Replacement days</span><b>' + fmtDays(approved.filter(r => r.type === 'RL').reduce((a, r) => a + r.days, 0)) + '</b></div></div>' +
    '<div class="field"><label>Export note</label><input id="peNote" value="Monthly leave snapshot"></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Cancel</button>' +
    '<button class="btn primary" data-action="pe-save">' + ico('down') + 'Create export</button></div>');
}

export function confirmPayrollExport() {
  const approved = state.requests.filter(r => r.status === 'APPROVED');
  const rec = {
    period: '2026-11', records: approved.length, days: approved.reduce((a, r) => a + r.days, 0),
    time: '18 Nov 10:55', by: state.role === 'boss' ? 'Boss' : 'HR Admin', note: $('peNote').value
  };
  state.payrollExports.unshift(rec);
  audit('PAYROLL_EXPORT', 'EXPORT', 'payroll_leave_exports/2026-11',
    rec.records + ' records · ' + fmtDays(rec.days) + ' days · ' + (rec.note || 'no note'));
  closeModal(); renderAll(); toast('Payroll export created for 2026-11', 'ok');
}

export function exportCSV() {
  const rows = [['Reference', 'Employee', 'Leave Type', 'Start', 'End', 'Days', 'Status', 'Department']];
  state.requests.forEach(r => rows.push([r.id, r.owner, r.type, r.start, r.end, r.days, r.status, r.dept || '']));
  const csv = rows.map(r => r.map(c => '"' + String(c).replace(/"/g, '""') + '"').join(',')).join('\r\n');
  const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'leave_requests_2026.csv';
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  toast('CSV exported', 'ok');
}

/* ============================================================
   Audit Trail
   ============================================================ */
export function renderAudit() {
  const body = $('auditBody');
  if (!body) return;
  const rows = state.audit.filter(a => state.auditFilter === 'all' || a.cat === state.auditFilter);
  $('auditCount').textContent = rows.length + ' of ' + state.audit.length + ' events shown';
  const tone = a => /^APPROVE|^BULK_APPROVE/.test(a) ? 'approved' :
    /REJECT|CANCEL/.test(a) ? 'rejected' :
      /CLARIFY|DELEGATE|ADJUST|POLICY_/.test(a) ? 'pending' : 'completed';
  body.innerHTML = rows.map(a =>
    '<tr><td style="white-space:nowrap" class="muted">' + esc(a.time) + '</td>' +
    '<td><b>' + esc(a.actor) + '</b></td>' +
    '<td><span class="tag ' + tone(a.action) + '">' + esc(a.action) + '</span></td>' +
    '<td>' + esc(a.cat) + '</td><td class="muted">' + esc(a.entity) + '</td>' +
    '<td>' + esc(a.detail) + '</td><td class="muted tiny">' + esc(a.ip) + '</td></tr>'
  ).join('') || '<tr><td colspan="7"><div class="empty">No audit events for this filter.</div></td></tr>';
}
