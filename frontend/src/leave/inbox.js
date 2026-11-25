/* inbox.js — role-scoped approval queues, review decisions and delegation. */

import {
  state, $, esc, ico, TYPE_INFO, ROLE_LABELS, fmt, fmtDays, iso, TODAY, hydrate,
  statusTag, typePill, initial, toast, audit, overlaps, isGlobalRole,
  actorLabel, applicantHTML, openModal, closeModal, modalHead, delegationActive
} from './core.js';
import { renderAll } from './router.js';
import { decideLeaveRequest } from './api.js';

let deciding = false;

function inScope(r) {
  if (state.role === 'manager' && !isGlobalRole() && r.dept !== state.user.department_code) return false;
  return true;
}

function actionQueue() {
  return state.requests.filter(r => {
    if (r.status !== 'PENDING' || !inScope(r)) return false;
    const step = r.steps[r.step - 1];
    return !!step && step.role === state.role;
  });
}

function fullQueue() {
  return state.requests.filter(r => inScope(r) && r.steps.some(s => s.role === state.role));
}

function canAct(r) {
  if (!r || r.status !== 'PENDING' || !inScope(r)) return false;
  const step = r.steps[r.step - 1];
  return !!step && step.role === state.role;
}

export function renderInbox() {
  const listEl = $('inboxList');
  if (!listEl) return;
  let list = state.inboxFilter === 'all' ? fullQueue() : actionQueue();
  $('inboxCountText').textContent = list.length + ' request(s) in queue';

  listEl.innerHTML = list.length ? list.map(r => {
    const balance = (state.balances[r.owner] || {})[r.type] || 0;
    const conflict = overlaps(r.start, r.end, r.id).filter(x => x.status === 'APPROVED');
    const dept = r.dept || (r.applicant && r.applicant.department_code) || '—';
    return '<div class="card inbox-card"><div class="inbox-top">' +
      '<input type="checkbox" class="inbox-check" data-id="' + r.id + '" style="width:16px;height:16px;margin-top:3px">' +
      '<div class="emp"><div class="av">' + initial(r.owner) + '</div><div><b>' + esc(r.owner) + '</b><span>' + esc(dept) + '</span></div></div>' +
      '<div class="grow"><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">' + typePill(r.type) + statusTag(r.status) + '</div>' +
      '<div class="inbox-meta"><span>Period <b>' + fmt(r.start) + ' – ' + fmt(r.end) + '</b></span><span>Days <b>' + fmtDays(r.days) + '</b></span>' +
      '<span>Submitted <b>' + esc(r.submitted) + '</b></span><span>Step <b>' + r.step + ' of ' + r.steps.length + '</b></span></div>' +
      '<div class="context">' + ico('info') + '<div><b>' + esc(r.reason) + '</b><br>Balance after approval: <b>' +
      (r.type === 'UL' ? 'Unlimited' : fmtDays(balance - r.days) + ' days') + '</b>' +
      (r.file ? ' · Document: <b>' + esc(r.file) + '</b>' : '') +
      (conflict.length ? ' · <span style="color:var(--red)"><b>' + conflict.length + ' approved leave overlap(s)</b></span>' : ' · No team conflicts') +
      '</div></div></div></div>' +
      '<div class="inbox-actions"><button class="btn ghost sm" data-action="detail" data-id="' + r.id + '">View details</button>' +
      '<div class="spacer"></div>' +
      (canAct(r) ? '<button class="btn reject sm" data-action="review" data-id="' + r.id + '">' + ico('x') + 'Reject</button>' +
        '<button class="btn approve sm" data-action="review" data-id="' + r.id + '">' + ico('check') + 'Approve</button>' : '<span class="tiny muted">Already actioned by you</span>') +
      '</div></div>';
  }).join('') : '<div class="card"><div class="empty">' + ico('check') + '<br>No requests awaiting your action.</div></div>';

  const del = delegationActive();
  if (del) {
    listEl.insertAdjacentHTML('afterbegin',
      '<div class="notice warn" style="margin-bottom:12px">' + ico('shuffle') +
      '<div><b>Delegation active:</b> approvals for new requests are routed to <b>' + esc(del.to) +
      '</b> from ' + fmt(del.from) + ' to ' + fmt(del.until) + '. Reason: ' + esc(del.reason) + '</div></div>');
  }
}

export function reviewRequest(id) {
  const r = state.requests.find(x => x.id === id);
  if (!canAct(r)) { toast('This request is not in your action queue.', 'bad'); return; }
  const applicant = r.applicant || state.peopleByName[r.owner] || null;
  openModal(modalHead('Review · ' + r.id) + '<div class="modal-body">' +
    '<div style="margin-bottom:12px">' + typePill(r.type) + ' ' + statusTag(r.status) + '</div>' +
    '<div class="lbl">Applicant details <span class="muted tiny">(staff record)</span></div>' + applicantHTML(applicant) +
    '<div class="lbl" style="margin-top:14px">Request</div>' +
    '<div class="detail-grid"><div><span>Days requested</span><b>' + fmtDays(r.days) + '</b></div>' +
    '<div><span>Period</span><b>' + fmt(r.start) + ' – ' + fmt(r.end) + '</b></div>' +
    '<div><span>Department</span><b>' + esc(r.dept || '—') + '</b></div>' +
    '<div><span>Current step</span><b>' + esc(r.steps[r.step - 1].name) + '</b></div></div>' +
    '<div class="notice mt16">' + ico('info') + '<div><b>Reason:</b> ' + esc(r.reason) + '</div></div>' +
    '<div class="lbl" style="margin-top:14px">Workflow</div><div class="seq">' + r.steps.map((s, i) =>
      '<div class="step" style="border-color:' + (i === r.step - 1 ? 'var(--primary)' : 'var(--line)') + '"><div class="sn">STEP ' + (i + 1) +
      '</div><b>' + esc(s.name) + '</b><span class="sr">' + esc(s.status) + '</span></div>' +
      (i < r.steps.length - 1 ? '<span class="arrow">→</span>' : '')).join('') + '</div>' +
    '<div class="lbl" style="margin-top:12px">Decision remark <span class="muted tiny">(required when rejecting)</span></div>' +
    '<textarea id="reviewRemark" placeholder="Add a note for the applicant…"></textarea><div id="reviewErr"></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Close</button>' +
    '<button class="btn ghost" data-action="decide" data-id="' + id + '" data-decision="clarify">' + ico('info') + 'Ask for clarification</button>' +
    '<button class="btn reject" data-action="decide" data-id="' + id + '" data-decision="reject">' + ico('x') + 'Reject</button>' +
    '<button class="btn approve" data-action="decide" data-id="' + id + '" data-decision="approve">' + ico('check') + 'Approve</button></div>', true);
}

export async function decide(id, decision) {
  if (deciding) return;
  const r = state.requests.find(x => x.id === id);
  if (!canAct(r)) { toast('This request is no longer in your action queue.', 'bad'); closeModal(); return; }
  const remarkEl = $('reviewRemark');
  const remark = remarkEl ? remarkEl.value.trim() : '';
  const actor = actorLabel();
  if ((decision === 'reject' || decision === 'clarify') && !remark) {
    $('reviewErr').innerHTML = '<div class="notice err" style="margin-top:8px">A remark is required for this decision.</div>';
    return;
  }

  deciding = true;
  try {
    const data = await decideLeaveRequest({ id, decision, remark });
    hydrate(data);
    const updated = data.request;
    if (decision === 'clarify') {
      audit('CLARIFY', 'LEAVE', id, 'Clarification requested at step ' + r.step + ' · ' + remark);
      toast('Clarification sent to ' + r.owner, 'warn');
    } else if (decision === 'reject') {
      audit('REJECT', 'LEAVE', id, 'Rejected at step ' + r.step + ' · ' + remark);
      toast(updated.id + ' rejected', 'bad');
    } else if (updated.status === 'APPROVED') {
      audit('APPROVE_FINAL', 'LEAVE', id, 'Final approval · ledger updated');
      toast(updated.id + ' approved · balance updated', 'ok');
    } else {
      audit('APPROVE_STEP', 'LEAVE', id, 'Step ' + r.step + ' approved · advanced to ' + updated.steps[updated.step - 1].name);
      toast(updated.id + ' advanced to ' + updated.steps[updated.step - 1].name);
    }
    closeModal();
    renderAll();
  } catch (err) {
    if ($('reviewErr')) {
      $('reviewErr').innerHTML = '<div class="notice err" style="margin-top:8px">' + esc(err.message || 'Could not save the decision.') + '</div>';
    }
    toast('Could not save the decision: ' + (err.message || 'Unknown error'), 'bad');
  } finally {
    deciding = false;
  }
}

export async function bulkApprove() {
  if (deciding) return;
  const ids = Array.from(document.querySelectorAll('.inbox-check:checked')).map(x => x.dataset.id);
  const actionable = ids.filter(id => canAct(state.requests.find(x => x.id === id)));
  if (!actionable.length) { toast('Select at least one request in your action queue.', 'warn'); return; }

  deciding = true;
  let approved = 0;
  let failed = 0;
  let lastError = '';
  try {
    for (const id of actionable) {
      try {
        const data = await decideLeaveRequest({ id, decision: 'approve', remark: '' });
        hydrate(data);
        audit('BULK_APPROVE', 'LEAVE', id, 'Bulk approval recorded');
        approved++;
      } catch (err) {
        failed++;
        lastError = err.message || 'Unknown error';
      }
    }
    renderAll();
    toast(approved + ' request(s) approved' + (failed ? ' · ' + failed + ' failed: ' + lastError : ''), failed ? 'warn' : 'ok');
  } finally {
    deciding = false;
  }
}

export function delegateModal() {
  const options = state.people
    .filter(p => p.full_name !== state.me)
    .map(p => '<option value="' + esc(p.full_name) + '">' + esc(p.full_name) + ' · ' + esc(p.position_title || ROLE_LABELS[p.role] || p.role) + '</option>')
    .join('');
  const until = new Date(TODAY);
  until.setDate(until.getDate() + 7);
  openModal(modalHead('Delegate approval authority') + '<div class="modal-body">' +
    '<div class="notice">' + ico('shuffle') + '<div>While delegated, new requests are routed to your substitute. The delegation is logged in the audit trail.</div></div>' +
    '<div class="field mt16"><label>Delegate to *</label><select id="delTo">' + options + '</select></div>' +
    '<div class="field-row"><div class="field"><label>From</label><input type="date" id="delFrom" value="' + iso(TODAY) + '"></div>' +
    '<div class="field"><label>Until</label><input type="date" id="delToDate" value="' + iso(until) + '"></div></div>' +
    '<div class="field"><label>Reason</label><textarea id="delReason" style="min-height:60px">Annual leave abroad</textarea></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Cancel</button>' +
    '<button class="btn primary" data-action="delegate-save">' + ico('check') + 'Save delegation</button></div>');
}

export function saveDelegation() {
  const who = $('delTo') ? $('delTo').value : '';
  const from = $('delFrom') ? $('delFrom').value : '';
  const until = $('delToDate') ? $('delToDate').value : '';
  const reason = $('delReason') ? $('delReason').value.trim() : '';
  if (!who || !from || !until || until < from) {
    toast('Choose a delegate and a valid date range.', 'bad');
    return;
  }
  state.delegation = { to: who, from, until, reason: reason || 'Approval cover' };
  audit('DELEGATE', 'ACCESS', who, 'Delegation ' + from + ' → ' + until + ' · ' + state.delegation.reason);
  closeModal(); renderAll(); toast('Delegation saved to ' + who + ' · new requests routed there', 'ok');
}
