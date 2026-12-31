/* apply.js — leave application form, live rule engine and submission. */

import {
  state, $, esc, ico, TYPE_INFO, allCodes, ROLE_LABELS, fmt, fmtDays, iso, TODAY, hydrate,
  carryInfo, CARRY_MAX,
  typePill, toast, audit, computeDays, workingDaysUntil, overlaps,
  openModal, closeModal, delegationActive
} from './core.js';
import { navigate } from './router.js';
import { submitLeaveRequest } from './api.js';
import { renderLeaveBreakdown } from './utils.js';

let submitting = false;

function currentPerson() {
  return state.peopleByName[state.me] || state.user || {};
}

function isProbation() {
  return !!currentPerson().probation;
}

function managerList() {
  return state.people.filter(p => p.role === 'manager');
}

function managerNameFor(id) {
  const hit = state.people.find(p => String(p.id) === String(id));
  return hit ? hit.full_name : '';
}

export function renderTypeGrid() {
  const probation = isProbation();
  $('typeGrid').innerHTML = allCodes().map(c => {
    const i = TYPE_INFO[c];
    const bal = (state.balances[state.me] || {})[c] || 0;
    const locked = c === 'AL' && probation;
    const meta = locked ? 'Probation — from month 7' : (c === 'UL' ? 'Unpaid' : fmtDays(bal) + ' days left');
    return '<button class="type-card ' + (state.draft.type === c ? 'on' : '') + (locked ? ' disabled' : '') + '" data-action="pick-type" data-type="' + c + '"' + (locked ? ' disabled' : '') + ' title="' + esc(i.name) + (locked ? ' — locked during probation' : (i.substitute ? ' — substitute required' : '')) + '">' +
      '<span class="tc">' + c + '</span><span class="tn">' + esc(i.name) + '</span><span class="tb">' + meta + '</span></button>';
  }).join('');
}

export function renderApprover() {
  const sel = $('applyApprover');
  if (!sel) return;
  const role = state.role;
  const required = ['staff', 'intern', 'hr_admin'].includes(role);
  const managers = managerList();
  const d = state.draft;

  if (!d.approverManager) {
    const own = managers.find(p => p.full_name === state.user.manager_name);
    if (own) d.approverManager = String(own.id);
  }

  sel.innerHTML = '<option value="">— Select approving manager —</option>' +
    managers.map(p => '<option value="' + esc(p.id) + '"' + (String(d.approverManager) === String(p.id) ? ' selected' : '') + '>' +
      esc(p.full_name) + (p.department_code ? ' · ' + esc(p.department_code) : '') + '</option>').join('');
  sel.disabled = !required;
  const hint = $('approverHint');
  if (hint) {
    hint.textContent = required
      ? 'Required — this manager reviews your request first.'
      : 'Not used: your approval route goes to ' + (role === 'manager' ? 'the Boss' : 'HR Admin') + '.';
  }
}

function requireApprover() {
  return ['staff', 'intern', 'hr_admin'].includes(state.role);
}

export function renderHandover() {
  const sel = $('applyHandover'), cur = state.draft.handover;
  const needSub = !!TYPE_INFO[state.draft.type].substitute;
  $('handoverLabel').innerHTML = needSub ? 'Substitute / handover colleague *' : 'Handover colleague';
  $('handoverHint').textContent = needSub
    ? 'Required for this leave type — assign cover before approval.'
    : 'Optional — assign a colleague to cover your work.';
  sel.innerHTML = '<option value="">' + (needSub ? '— Select substitute * —' : '— Select (optional) —') + '</option>' +
    state.people.filter(p => p.full_name !== state.me).map(p => '<option ' + (cur === p.full_name ? 'selected' : '') + '>' + esc(p.full_name) + '</option>').join('');
}

export function updateApply() {
  const d = state.draft, info = TYPE_INFO[d.type];
  const c = computeDays(d.start, d.end, d.startSession, d.endSession, d.type);
  const bal = (state.balances[state.me] || {})[d.type] || 0;
  const carry = d.type === 'AL' ? carryInfo(d.start) : null;
  const usableCarry = carry ? carry.usable : 0;
  const available = bal + usableCarry;
  const after = available - c.days;
  const carryUsed = Math.min(c.days, usableCarry);
  $('sumDays').textContent = fmtDays(c.days);
  $('sumBefore').textContent = d.type === 'UL' ? 'Unlimited'
    : fmtDays(bal) + ' days' + (usableCarry > 0 ? ' + ' + fmtDays(usableCarry) + ' carry (' + carry.from_year + ')' : '');
  $('sumAfter').innerHTML = d.type === 'UL' ? 'Unlimited'
    : (after < 0 ? '<span style="color:var(--red)">' + fmtDays(after) + ' days</span>' : fmtDays(after) + ' days');
  $('sumBreakdown').innerHTML = c.lines.length
    ? renderLeaveBreakdown(c.lines)
    : '<span class="muted tiny">Select dates to see day-by-day calculation.</span>';
  $('sumBreakdown').style.display = c.lines.length > 7 ? 'block' : 'flex';
  $('sumBreakdown').style.flexWrap = 'wrap';
  $('sumBreakdown').style.gap = '8px';
  $('sumBreakdown').style.minWidth = '0';

  let warn = '';
  if (c.ph) warn += '<div class="notice warn" style="margin-top:8px">' + ico('info') + '<div><b>' + c.ph + ' public holiday' + (c.ph > 1 ? 's' : '') + '</b> inside range — not deducted.</div></div>';
  if (c.we) warn += '<div class="notice" style="margin-top:8px">' + ico('info') + '<div>' + c.we + ' weekend day(s) included in the selected range.</div></div>';
  if (carryUsed > 0) warn += '<div class="notice warn" style="margin-top:8px">' + ico('info') + '<div><b>' + fmtDays(carryUsed) + ' day(s) from carry-forward ' + carry.from_year + '</b> — usable only until 31 Mar ' + carry.to_year + '. Any unused days are then gone.</div></div>';
  if (after < 0 && !info.negative) warn += '<div class="notice err" style="margin-top:8px">' + ico('alert') + '<div>Insufficient balance — ' + (TYPE_INFO[d.type]?.name || d.type) + ' does not allow a negative balance.</div></div>';
  if (c.days % 0.5 !== 0) warn += '<div class="notice err" style="margin-top:8px">Invalid half-day calculation.</div>';
  if (d.type === 'AL' && isProbation()) warn += '<div class="notice err" style="margin-top:8px">' + ico('alert') + '<div>Annual Leave is unavailable during probation — it accrues from month 7 of service.</div></div>';
  $('sumWarnings').innerHTML = warn;

  const need = info.notice ? workingDaysUntil(d.start, { restDays: state.user.rest_days }) : 0;
  const docNeeded = info.doc && c.days > 3;
  const ov = overlaps(d.start, d.end, d.editId, state.me);
  const noticeOk = !info.notice || need >= info.notice || d.waived;
  const docLabel = d.type === 'ML'
    ? 'Required (medical certificate / expected delivery date (EDD) letter)'
    : (d.type === 'MC' || d.type === 'HL'
      ? 'Required (MC for >3 days)'
      : 'Required (supporting document)');
  const policy = [
    ['Notice period', d.waived ? 'WAIVED by authorised approver' : (info.notice ? info.notice + ' working days advance' + (d.start ? ' (' + need + ' available)' : '') : (d.type === 'EL' ? 'Post-approval allowed (24h)' : 'No minimum')), noticeOk],
    ['Substitute', info.substitute ? (d.handover ? 'Found — ' + d.handover + ' assigned before approval' : 'Required — find a substitute before approval') : 'Not required for this leave type', !info.substitute || !!d.handover],
    ['Approving manager', requireApprover() ? (d.approverManager ? 'Selected — ' + (managerNameFor(d.approverManager) || 'manager') : 'Required — select a department manager') : 'Not required for your role', !requireApprover() || !!d.approverManager],
    ['Balance', d.type === 'UL' ? 'Unpaid — discretionary' : fmtDays(available) + ' days available' + (usableCarry ? ' (incl. ' + fmtDays(usableCarry) + ' carry)' : ''), !info.negative ? after >= 0 : true],
    ['Carry-forward', d.type === 'AL'
      ? (usableCarry > 0
        ? fmtDays(usableCarry) + ' day(s) from ' + carry.from_year + ' · expires 31 Mar ' + carry.to_year
        : 'Max ' + CARRY_MAX + ' day(s) from last year, only for leave starting 1 Jan – 31 Mar ' + carry.to_year)
      : ((info.accrual || 'N/A') + ' / ' + (info.carry && info.carry !== 'N/A' ? info.carry : 'No carry-forward')), true],
    ['Supporting document', docNeeded ? docLabel : 'Not required for this selection', !docNeeded || !!d.file],
    ['Date overlap', ov.length ? ov.length + ' conflicting request(s) found' : 'No conflicting requests', ov.length === 0],
    ['Statutory basis', info.statutory ? 'Employment Act 1955 (Act 265)' : 'Company policy', true],
    ['Half-day option', 'Morning / afternoon session deducts 0.5 day', true]
  ];
  $('policyList').innerHTML = policy.map((p, i) => '<li>' + ico(p[2] ? 'check' : 'x', 'sm') +
    '<div><b>' + p[0] + '</b><br><span class="muted">' + p[1] + '</span>' +
    (i === 0 && !noticeOk && (state.role === 'hr_admin' || state.role === 'boss') ? '<br><span class="link" data-action="waive-notice">Waive notice period</span>' : '') +
    (i === 0 && d.waived ? '<br><span class="link" data-action="unwaive-notice">Remove waiver</span>' : '') +
    '</div><span class="' + (p[2] ? 'ok' : 'bad') + '" style="margin-left:auto">' + ico(p[2] ? 'check' : 'x', 'sm') + '</span></li>').join('');
}

export function renderApply() {
  const d = state.draft;
  if (!TYPE_INFO[d.type]) d.type = 'AL';
  const info = TYPE_INFO[d.type];
  renderTypeGrid();
  renderHandover();
  renderApprover();
  const start = $('applyStart');
  const end = $('applyEnd');
  if (start) start.value = d.start || '';
  if (end) end.value = d.end || '';
  const reason = $('applyReason');
  if (reason) reason.value = d.reason || '';
  const charCount = $('charCount');
  if (charCount) charCount.textContent = String((d.reason || '').length);
  const docHint = d.type === 'ML' ? 'medical certificate / expected delivery date (EDD) letter' : (d.type === 'MC' || d.type === 'HL' ? 'medical certificate / supporting file' : 'supporting file');
  const fileLabel = $('fileLabel');
  if (fileLabel) fileLabel.innerHTML = d.file ? '<b>' + esc(d.file) + '</b> attached - click to replace' : 'Click to upload <b>' + docHint + '</b>';
  const fileHint = $('fileHint');
  if (fileHint) {
    if (d.type === 'ML') {
      fileHint.textContent = 'Required for Maternity Leave (medical certificate / expected delivery date (EDD) letter).';
    } else if (d.type === 'PL') {
      fileHint.textContent = 'Required for Paternity Leave above 3 days (supporting document).';
    } else if (d.type === 'MC' || d.type === 'HL') {
      fileHint.textContent = 'Required for ' + (info.name || d.type) + ' above 3 days (medical certificate).';
    } else if (info.doc) {
      fileHint.textContent = 'Required for ' + (info.name || d.type) + ' above 3 days (supporting document).';
    } else {
      fileHint.textContent = 'Optional supporting document.';
    }
  }
  const session = $('applySession');
  if (session) session.value = (d.startSession === d.endSession) ? d.startSession : 'FULL';
  const summary = $('applySummary');
  if (summary) {
    summary.innerHTML = '<div class="card-head"><h3>Live summary</h3><span class="pill">Rule engine</span></div>' +
      '<div class="summary-big"><span id="sumDays">0</span><small>days requested</small></div>' +
      '<div class="sum-line"><span>Balance before</span><b id="sumBefore">-</b></div>' +
      '<div class="sum-line"><span>Balance after approval</span><b id="sumAfter">-</b></div>' +
      '<div class="lbl" style="margin-top:12px">Day-by-day breakdown</div><div class="breakdown" id="sumBreakdown"></div><div id="sumWarnings"></div>';
  }
  const policyCard = $('policyCard');
  if (policyCard) {
    policyCard.innerHTML = '<div class="card-head"><h3>Policy check</h3>' + typePill(d) + '</div><ul class="policy-list" id="policyList"></ul>' +
      '<div class="notice mt16">' + ico('info') + '<div><b>' + info.name + '</b> · ' + info.accrual + '<br><span class="tiny">' + ((info.carry && info.carry !== 'N/A') ? info.carry : 'No carry-forward') + ' · ' + (info.paid ? 'Paid' : 'Unpaid') + '</span>' +
      (d.type === 'AL' ? '<br><span class="tiny">Carry-forward: max ' + CARRY_MAX + ' day(s) from last year, usable 1 Jan - 31 Mar only; unused days expire after March.</span>' : '') + '</div></div>';
    const del = delegationActive();
    if (del) policyCard.insertAdjacentHTML('beforeend', '<div class="notice warn mt16">' + ico('shuffle') + '<div><b>Approval delegated</b> to ' + esc(del.to) + ' until ' + fmt(del.until) + '.</div></div>');
  }
  updateApply();
}

export function validateApply() {
  const d = state.draft, info = TYPE_INFO[d.type], errs = [];
  const c = computeDays(d.start, d.end, d.startSession, d.endSession, d.type);
  if (c.error) errs.push(c.error);
  if (!d.start || !d.end) errs.push('Start date and end date are required.');
  if (c.days <= 0) errs.push('The selected range contains no working days.');
  if (!d.reason.trim()) errs.push('Please enter a reason.');
  if (d.start && d.end && overlaps(d.start, d.end, d.editId, state.me).length) errs.push('Dates overlap with an existing pending/approved request.');
  if (info.notice && !d.waived && d.start && workingDaysUntil(d.start, { restDays: state.user.rest_days }) < info.notice) errs.push('Notice period of ' + info.notice + ' working days is not met. Ask HR for a waiver.');
  if (info.doc && c.days > 3 && !d.file) errs.push('Supporting document is required for ' + fmtDays(c.days) + ' days of ' + (TYPE_INFO[d.type]?.name || d.type) + (d.type === 'ML' ? ' (medical certificate / expected delivery date (EDD) letter).' : (d.type === 'MC' || d.type === 'HL' ? ' (medical certificate).' : '.')));
  if (info.substitute && !d.handover) errs.push('Find a substitute (handover colleague) for ' + (TYPE_INFO[d.type]?.name || d.type) + ' before approval.');
  if (requireApprover() && !d.approverManager) errs.push('Please select an Approving Manager.');
  if (d.type === 'AL' && isProbation()) errs.push('Annual Leave is unavailable during probation — it accrues from month 7 of service.');
  if (!info.negative) {
    const bal = (state.balances[state.me] || {})[d.type] || 0;
    const carry = d.type === 'AL' ? carryInfo(d.start) : null;
    const available = bal + (carry ? carry.usable : 0);
    if (c.days > available) errs.push(d.type === 'AL'
      ? 'Insufficient Annual Leave balance. Carry-forward (max ' + CARRY_MAX + ' days) is only usable for leave starting 1 Jan – 31 Mar.'
      : 'Insufficient ' + (TYPE_INFO[d.type]?.name || d.type) + ' balance.');
  }
  return errs;
}

/* Build the approval chain from the logged-in user's role. */
export function approvalSteps(needsSub, handover, days) {
  const steps = [];
  const approverName = managerNameFor(state.draft.approverManager) || state.user.manager_name || 'Manager';
  if (needsSub) steps.push({ name: handover ? 'Substitute · ' + handover : 'Find substitute', role: 'staff', status: handover ? 'approved' : 'pending' });
  switch (state.user.role) {
    case 'manager':
      steps.push({ name: 'Boss', role: 'boss', status: 'pending' }); // Only dept managers go to Boss
      break;
    case 'hr_admin':
      steps.push({ name: 'Department Manager · ' + approverName, role: 'manager', status: 'pending' });
      break;
    case 'boss':
      steps.push({ name: 'HR Admin (record & finalisation)', role: 'hr_admin', status: 'pending' });
      break;
    default:
      steps.push({ name: 'Department Manager · ' + approverName, role: 'manager', status: 'pending' });
      steps.push({ name: 'HR Admin', role: 'hr_admin', status: 'pending' });
  }
  return steps;
}

export async function submitLeave(saveDraft) {
  if (submitting) return;
  const d = state.draft;
  if (!saveDraft) {
    const errs = validateApply();
    if (errs.length) {
      $('applyErrors').innerHTML = '<div class="errbox notice err">' + ico('alert') + '<div><b>Please fix ' + errs.length + ' issue' + (errs.length > 1 ? 's' : '') + ':</b><br>' + errs.map(e => '• ' + esc(e)).join('<br>') + '</div></div>';
      return;
    }
  }

  const c = computeDays(d.start, d.end, d.startSession, d.endSession, d.type);
  submitting = true;
  try {
    const data = await submitLeaveRequest({
      type: d.type,
      start: d.start,
      end: d.end,
      start_session: d.startSession,
      end_session: d.endSession,
      days: c.days,
      reason: d.reason,
      handover: d.handover || '',
      file: d.file,
      waived: !!d.waived,
      carry_days: d.type === 'AL' ? Math.min(c.days, carryInfo(d.start).usable) : 0,
      carry_year: d.type === 'AL' && carryInfo(d.start).usable > 0 ? carryInfo(d.start).from_year : null,
      approver_manager_id: d.approverManager || null,
      save_draft: !!saveDraft,
      edit_id: d.editId || null
    });
    hydrate(data);
    const req = data.request;
    audit(saveDraft ? (d.editId ? 'DRAFT_UPDATE' : 'DRAFT_CREATE') : (d.editId ? 'RESUBMIT' : 'SUBMIT'),
      'LEAVE', req.id, (saveDraft ? 'Draft saved' : 'Submitted') + ' · ' + d.type + ' ' + d.start + ' → ' + d.end);

    state.draft = { type: d.type, start: '', end: '', startSession: 'FULL', endSession: 'FULL', reason: '', handover: '', file: null, waived: false, editId: null, approverManager: d.approverManager || '' };
    $('applyErrors').innerHTML = '';
    $('applyStart').value = '';
    $('applyEnd').value = '';
    state.reqTab = 'new'; state.reqFilter = 'all'; state.reqSearch = '';
    if ($('reqSearch')) $('reqSearch').value = '';
    if ($('reqFilter')) $('reqFilter').value = 'all';
    toast(saveDraft ? 'Draft ' + (d.editId ? 'updated' : 'saved') : req.id + ' submitted · sent to the approval queue', saveDraft ? '' : 'ok');
    navigate('requests');
  } catch (err) {
    $('applyErrors').innerHTML = '<div class="errbox notice err">' + ico('alert') + '<div>' + esc(err.message || 'Could not save the request.') + '</div></div>';
    toast('Could not save the request: ' + (err.message || 'Unknown error'), 'bad');
  } finally {
    submitting = false;
  }
}

export function editRequest(id) {
  const r = state.requests.find(x => x.id === id);
  if (!r || !(r.owner === state.me || state.role === 'hr_admin' || state.role === 'boss') || !['DRAFT', 'REJECTED'].includes(r.status)) return;
  const session = (r.ss || 'FULL') === (r.es || 'FULL') ? (r.ss || 'FULL') : 'FULL';
  state.draft = {
    type: r.type, start: r.start, end: r.end, startSession: session, endSession: session,
    reason: r.reason, handover: r.handover === '—' ? '' : r.handover, file: r.file,
    waived: !!r.waived, editId: r.id,
    approverManager: r.approver_manager_id != null ? String(r.approver_manager_id) : ''
  };
  closeModal();
  navigate('apply');
  toast('Editing ' + r.id + ' — resubmit to restart approval');
}
