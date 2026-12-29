/* requests.js — New/Past tabs, details modal and own-request cancellation. */

import {
  state, $, esc, ico, TYPE_INFO, fmt, fmtDays, hydrate,
  statusTag, typePill, leaveTypeName, applicantHTML, initial, toast, ROLE_LABELS,
  computeDays, canCancel, isGlobalRole, deptScope,
  openModal, closeModal, modalHead
} from './core.js';
import { navigate } from './router.js';
import { cancelLeaveRequest } from './api.js';
import { renderLeaveBreakdown } from './utils.js';

const OPEN_STATUSES = ['DRAFT', 'PENDING'];
const PAST_STATUSES = ['APPROVED', 'REJECTED', 'CANCELLED'];

export function scopedRequests() {
  return isGlobalRole() ? state.requests : state.requests.filter(r => r.owner === state.me);
}

export function filteredRequests() {
  const q = state.reqSearch.toLowerCase();
  const statuses = state.reqTab === 'new' ? OPEN_STATUSES : PAST_STATUSES;
  return scopedRequests().filter(r => {
    const typeName = leaveTypeName(r.type).toLowerCase();
    return statuses.includes(r.status) &&
      (state.reqFilter === 'all' || r.status === state.reqFilter) &&
      (!q || r.id.toLowerCase().includes(q) || r.type.toLowerCase().includes(q) || typeName.includes(q) || r.owner.toLowerCase().includes(q));
  });
}

export function renderRequests() {
  const scoped = scopedRequests(), list = filteredRequests();
  $('newReqCount').textContent = scoped.filter(r => OPEN_STATUSES.includes(r.status)).length;
  $('pastReqCount').textContent = scoped.filter(r => PAST_STATUSES.includes(r.status)).length;
  document.querySelectorAll('#reqTabs .tab').forEach(t => t.classList.toggle('on', t.dataset.tab === state.reqTab));
  const opts = state.reqTab === 'new' ? ['all', 'DRAFT', 'PENDING'] : ['all', 'APPROVED', 'REJECTED', 'CANCELLED'];
  $('reqFilter').innerHTML = opts.map(o => '<option value="' + o + '">' + (o === 'all' ? 'All statuses' : o.charAt(0) + o.slice(1).toLowerCase()) + '</option>').join('');
  $('reqFilter').value = state.reqFilter;
  $('reqCount').textContent = list.length + ' record(s)';
  const empty = state.reqTab === 'new'
    ? 'No new requests. Apply leave and your pending request will appear here.'
    : 'No past requests yet.';
  $('requestsBody').innerHTML = list.length ? list.map(r =>
    '<tr><td><b>' + r.id + '</b></td><td>' + typePill(r) + '</td><td>' + fmt(r.start) + ' – ' + fmt(r.end) + '</td><td><b>' + fmtDays(r.days) + '</b></td><td class="muted">' + esc(r.submitted) + '</td><td>' + statusTag(r.status) + '</td>' +
    '<td style="text-align:right;white-space:nowrap"><button class="btn ghost sm" data-action="detail" data-id="' + r.id + '">Details</button> ' +
    ((r.owner === state.me || isGlobalRole()) && ['DRAFT', 'REJECTED'].includes(r.status) ? '<button class="btn ghost sm" data-action="edit" data-id="' + r.id + '">Edit &amp; resubmit</button> ' : '') +
    (canCancel(r) && ['PENDING', 'DRAFT'].includes(r.status) ? '<button class="btn ghost sm" data-action="cancel" data-id="' + r.id + '">Cancel</button>' : '') + '</td></tr>'
  ).join('') : '<tr><td colspan="7"><div class="empty">' + ico('list') + '<br>' + empty + '</div></td></tr>';
}

function canView(r) {
  if (!r) return false;
  if (r.owner === state.me || isGlobalRole()) return true;
  if (state.role === 'manager' && r.dept === state.user.department_code) return true;
  // The Team Calendar shows approved leave inside the viewer's department.
  // Staff/interns may open those entries read-only; all edit/cancel actions in
  // the modal remain gated to the owner or a global role.
  return r.status === 'APPROVED' && !!r.dept && r.dept === deptScope();
}

export function requestDetail(id) {
  const r = state.requests.find(x => String(x.id) === String(id));
  if (!r) { toast('Request not found.', 'bad'); return; }
  if (!canView(r)) { toast('You can only open requests you own or are assigned to review.', 'bad'); return; }
  try {
    const c = computeDays(r.start, r.end, r.ss || 'FULL', r.es || 'FULL', r.type);
    const daily = renderLeaveBreakdown((c && c.lines) || []);
    const applicant = r.applicant || null;
    const typeInfo = TYPE_INFO[r.type] || {};
    const steps = Array.isArray(r.steps) ? r.steps : [];
    const stepIndex = Math.max(0, (Number(r.step) || 1) - 1);
    const current = steps[stepIndex] || steps[0] || null;
    const timeline = Array.isArray(r.timeline) ? r.timeline : [];
    const periodStart = r.start ? fmt(r.start, { day: 'numeric', month: 'long', year: 'numeric' }) : '-';
    const periodEnd = r.end ? fmt(r.end, { day: 'numeric', month: 'long', year: 'numeric' }) : '-';
    const head = modalHead((r.id || 'Request') + ' · ' + leaveTypeName(r), false);
    const status = statusTag(r.status);
    const pill = typePill(r);
    const applicantBlock = applicantHTML(applicant);
    const approver = (Array.isArray(state.people) ? state.people.find(p => String(p.id) === String(r.approver_manager_id)) : null) || {};
    const timelineHtml = (timeline.map(t => {
      const st = t && t.status === 'ok' ? 'ok' : t && t.status === 'bad' ? 'bad' : 'pend';
      return '<li class="' + st + '"><b>' + esc((t && t.label) || 'Update') + '</b><span>' + esc((t && t.by) || '-') + ' · ' + esc((t && t.time) || '-') + '</span>' + (t && t.note && t.note !== '—' ? '<p>' + esc(t.note) + '</p>' : '') + '</li>';
    }).join('') || '<li class="pend"><b>No timeline yet</b><span>—</span></li>');
    const html = head +
      '<div class="modal-body">' +
      '<div style="margin-bottom:14px">' + status + ' ' + pill + (typeInfo.statutory ? ' <span class="tag statutory">Statutory</span>' : ' <span class="tag policy">Policy</span>') + (r.waived ? ' <span class="tag pending">Notice waived</span>' : '') + '</div>' +
      '<div class="lbl">Applicant details <span class="muted tiny">(staff record)</span></div>' + applicantBlock +
      '<div class="lbl" style="margin-top:14px">Request</div>' +
      '<div class="detail-grid">' +
        '<div><span>Period</span><b>' + periodStart + ' → ' + periodEnd + '</b></div>' +
        '<div><span>Total days</span><b>' + fmtDays(r.days) + ' day(s)</b></div>' +
        '<div><span>Start / end session</span><b>' + (r.ss === 'FULL' ? 'Full day' : r.ss === 'AM' ? 'Morning (0.5)' : 'Afternoon (0.5)') + ' → ' + (r.es === 'FULL' ? 'Full day' : r.es === 'AM' ? 'Morning (0.5)' : 'Afternoon (0.5)') + '</b></div>' +
        '<div><span>Handover</span><b>' + esc(r.handover || '—') + '</b></div>' +
        '<div><span>Approving manager</span><b>' + esc(approver.full_name || '—') + '</b></div>' +
        '<div><span>Document</span><b>' + esc(r.file || '—') + '</b></div>' +
        '<div><span>Submitted</span><b>' + esc(r.submitted || '—') + '</b></div>' +
        '<div><span>Workflow</span><b>' + (steps.length === 1 ? 'Single approval step' : steps.length ? 'Sequential · ' + steps.length + ' steps' : '—') + '</b></div>' +
      '</div>' +
      '<div class="lbl">Reason</div><div class="notice">' + esc(r.reason || '—') + '</div>' +
      '<div class="lbl" style="margin-top:14px">Day breakdown <span class="muted tiny">(leave_request_days)</span></div><div class="breakdown" style="min-width:0;overflow:visible;max-width:100%">' + daily + '</div>' +
      '<div class="lbl" style="margin-top:10px">Approval timeline <span class="muted tiny">(leave_approvals)</span></div>' +
      '<ul class="timeline">' + timelineHtml + '</ul>' +
      (r.status === 'PENDING' && current ? '<div class="notice warn">' + ico('clock') + '<div>Currently at <b>' + esc(current.name || (ROLE_LABELS && ROLE_LABELS[current.role]) || 'Approver') + '</b>. Balance is debited only on final approval.</div></div>' : '') +
      '</div><div class="modal-foot">' +
        ((r.owner === state.me || isGlobalRole()) && ['DRAFT', 'REJECTED'].includes(r.status) ? '<button class="btn ghost" data-action="edit" data-id="' + r.id + '">Edit &amp; resubmit</button>' : '') +
        (canCancel(r) && ['PENDING', 'DRAFT'].includes(r.status) ? '<button class="btn ghost" data-action="cancel" data-id="' + r.id + '">Cancel request</button>' : '') +
        '<button class="btn primary" data-action="close-modal">Close</button></div>';
    openModal(html, true);
  } catch (err) {
    console.error('requestDetail open failed', err, r);
    const msg = (err && (err.stack || err.message || String(err))) || 'Unknown error';
    toast('Could not open request details: ' + ((err && err.message) || String(err)), 'bad');
    if (typeof window !== 'undefined') window.__leaveLastDetailError = msg;
  }
}

export function cancelRequest(id) {
  const r = state.requests.find(x => x.id === id);
  if (!canCancel(r) || r.status === 'APPROVED') { toast('You can only cancel your own pending requests.', 'bad'); return; }
  openModal(modalHead('Cancel request · ' + id) + '<div class="modal-body">' +
    '<div class="notice warn">' + ico('alert') + '<div>You are about to cancel this <b>' + esc(leaveTypeName(r)) + '</b> request (' + fmt(r.start) + ' – ' + fmt(r.end) + '). No balance change will occur.</div></div>' +
    '<div class="field mt16"><label>Reason for cancellation *</label><textarea id="cancelReason" placeholder="e.g. Plans changed"></textarea></div></div>' +
    '<div class="modal-foot"><button class="btn ghost" data-action="close-modal">Keep request</button>' +
    '<button class="btn reject" data-action="cancel-confirm" data-id="' + id + '">' + ico('x') + 'Confirm cancel</button></div>');
}

export async function confirmCancel(id) {
  const reason = $('cancelReason').value.trim();
  if (!reason) { toast('Please provide a cancellation reason.', 'bad'); return; }
  const r = state.requests.find(x => x.id === id);
  if (!canCancel(r) || r.status === 'APPROVED') { toast('You can only cancel your own pending requests.', 'bad'); return; }
  try {
    const data = await cancelLeaveRequest({ id, reason });
    hydrate(data);
    closeModal();
    navigate('requests');
    toast(id + ' cancelled', 'bad');
  } catch (err) {
    toast('Could not cancel the request: ' + (err.message || 'Unknown error'), 'bad');
  }
}
