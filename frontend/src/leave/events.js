/* events.js — single delegated event layer for the whole app. */

import {
  state, $, esc, TODAY, toast, audit, closeModal
} from './core.js';
import { navigate, renderAll, ALLOWED } from './router.js';
import { renderApply, updateApply, submitLeave, editRequest } from './apply.js';
import { renderRequests, requestDetail, cancelRequest, confirmCancel } from './requests.js';
import {
  renderInbox, reviewRequest, decide, bulkApprove, delegateModal, saveDelegation
} from './inbox.js';
import { renderCalendar, renderDepartmentFilters } from './calendar.js';
import {
  renderLeaveTypes, editLeaveType, saveLeaveType, addLeaveType, createLeaveType,
  renderWorkflow, addStep, scopeModal, saveWorkflow,
  renderHolidays, addHoliday, saveHoliday, removeHoliday, renderLedger, adjustModal, postAdjustment,
  renderReports, payrollExportModal, confirmPayrollExport, exportCSV, renderAudit
} from './admin.js';
import { toggleNotif } from './notifications.js';
import { markAllNotificationsRead } from './api.js';

let bound = false;

export function bindEvents() {
  if (bound) return;
  bound = true;

  document.addEventListener('click', event => {
    const el = event.target.closest('[data-action]');
    if (!el) return;
    const action = el.dataset.action;
    const id = el.dataset.id;

    if (action !== 'notif') {
      const pop = document.querySelector('.notif-pop');
      if (pop) pop.remove();
    }

    switch (action) {
      case 'goto': navigate(el.dataset.screen); break;
      case 'toggle-menu': $('sidebar').classList.toggle('open'); break;
      case 'notif': toggleNotif(); break;
      case 'notif-read': markAllNotificationsRead(); break;
      case 'notif-goto': {
        const allowed = ALLOWED[state.role] || ALLOWED.staff;
        if (el.dataset.screen && allowed.includes(el.dataset.screen)) navigate(el.dataset.screen);
        else toast('That screen is not available for your role.', 'bad');
        break;
      }
      case 'close-modal': closeModal(); break;
      case 'toggle-breakdown': {
        const wrap = el.closest('.breakdown');
        if (!wrap) break;
        const rest = wrap.querySelector('.breakdown-rest');
        if (!rest) break;
        const open = rest.style.display !== 'none';
        rest.style.display = open ? 'none' : '';
        el.textContent = open ? (el.dataset.more || 'Show all') : (el.dataset.less || 'Collapse');
        break;
      }
      case 'toggle-dark': {
        window.dispatchEvent(new CustomEvent('leave:toggle-dark'));
        break;
      }
      case 'logout': window.dispatchEvent(new CustomEvent('leave:logout')); break;

      case 'pick-type': state.draft.type = el.dataset.type; renderApply(); break;
      case 'pick-file': $('applyFile').click(); break;
      case 'save-draft': submitLeave(true); break;
      case 'submit-leave': submitLeave(false); break;
      case 'detail': requestDetail(id); break;
      case 'req-tab':
        state.reqTab = el.dataset.tab;
        state.reqFilter = 'all';
        state.reqSearch = '';
        if ($('reqFilter')) $('reqFilter').value = 'all';
        if ($('reqSearch')) $('reqSearch').value = '';
        renderRequests();
        break;
      case 'edit': editRequest(id); break;
      case 'waive-notice':
        state.draft.waived = true;
        renderApply();
        audit('NOTICE_WAIVER', 'LEAVE', state.draft.editId || 'DRAFT', 'Notice period waived by authorised approver for ' + state.draft.type);
        toast('Notice period waived — policy check updated', 'ok');
        break;
      case 'unwaive-notice':
        state.draft.waived = false;
        renderApply();
        audit('NOTICE_UNWAIVE', 'LEAVE', state.draft.editId || 'DRAFT', 'Notice waiver removed');
        toast('Waiver removed');
        break;

      case 'cancel': cancelRequest(id); break;
      case 'cancel-confirm': confirmCancel(id); break;
      case 'review': reviewRequest(id); break;
      case 'decide': decide(id, el.dataset.decision); break;
      case 'bulk-approve': bulkApprove(); break;
      case 'delegate': delegateModal(); break;
      case 'delegate-save': saveDelegation(); break;

      case 'cal-prev':
        state.calMonth = new Date(state.calMonth.getFullYear(), state.calMonth.getMonth() - 1, 1);
        renderCalendar();
        break;
      case 'cal-next':
        state.calMonth = new Date(state.calMonth.getFullYear(), state.calMonth.getMonth() + 1, 1);
        renderCalendar();
        break;
      case 'cal-today':
        state.calMonth = new Date(TODAY.getFullYear(), TODAY.getMonth(), 1);
        renderCalendar();
        break;

      case 'lt-edit': editLeaveType(el.dataset.code); break;
      case 'lt-save': saveLeaveType(el.dataset.code); break;
      case 'add-leavetype': addLeaveType(); break;
      case 'nt-save': createLeaveType(); break;

      case 'wf-mode': state.workflow.mode = el.dataset.mode; renderWorkflow(); break;
      case 'wf-add': addStep(); break;
      case 'wf-remove': state.workflow.steps.splice(Number(el.dataset.i), 1); renderWorkflow(); break;
      case 'scope-add': scopeModal(); break;
      case 'scope-save':
        state.workflow.scopes.push({ type: $('scType').value, value: $('scValue').value || 'All' });
        closeModal(); renderWorkflow(); toast('Scope rule added');
        break;
      case 'scope-remove': state.workflow.scopes.splice(Number(el.dataset.i), 1); renderWorkflow(); break;
      case 'save-workflow': saveWorkflow(); break;

      case 'add-holiday': addHoliday(); break;
      case 'nh-save': saveHoliday(); break;
      case 'hol-delete': removeHoliday(id); break;

      case 'ledger-pick': {
        const name = el.dataset.emp || '';
        if (name) {
          state.ledgerEmp = name;
          state.ledgerQuery = name;
          const inp = $('ledgerEmp');
          if (inp) inp.value = name;
        }
        state.ledgerOpen = false;
        renderLedger();
        break;
      }
      case 'ledger-clear': {
        state.ledgerQuery = '';
        state.ledgerOpen = true;
        const inp = $('ledgerEmp');
        if (inp) { inp.value = ''; inp.focus(); }
        renderLedger();
        break;
      }

      case 'adjust': adjustModal(); break;
      case 'ad-save': postAdjustment(); break;
      case 'export': exportCSV(); break;
      case 'payroll-export': payrollExportModal(); break;
      case 'pe-save': confirmPayrollExport(); break;
    }
  });

  document.addEventListener('change', event => {
    const el = event.target;
    const action = el.dataset ? el.dataset.action : '';

    if (el.id === 'applyStart') { state.draft.start = el.value; updateApply(); return; }
    if (el.id === 'applyEnd') { state.draft.end = el.value; updateApply(); return; }
    if (el.id === 'applySession') {
      state.draft.startSession = el.value;
      state.draft.endSession = el.value;
      updateApply();
      return;
    }
    if (el.id === 'applyHandover') { state.draft.handover = el.value; updateApply(); return; }
    if (el.id === 'applyApprover') { state.draft.approverManager = el.value; updateApply(); return; }
    if (el.id === 'applyFile') {
      state.draft.file = el.files && el.files[0] ? el.files[0].name : null;
      renderApply();
      return;
    }
    if (action === 'req-filter' || el.id === 'reqFilter') { state.reqFilter = el.value; renderRequests(); return; }
    if (action === 'inbox-filter' || el.id === 'inboxFilter') { state.inboxFilter = el.value; renderInbox(); return; }
    if (action === 'cal-filter' || el.id === 'calDept') { state.calDept = el.value; renderCalendar(); return; }
    if (el.id === 'holYear' || el.id === 'holState' || action === 'hol-filter') { renderHolidays(); return; }
    if (action === 'rep-filter' || el.id === 'repYear' || el.id === 'repDept') {
      if (el.id === 'repYear') state.repYear = Number(el.value);
      else state.repDept = el.value;
      renderReports();
      return;
    }
    if (action === 'audit-filter' || el.id === 'auditFilter') { state.auditFilter = el.value; renderAudit(); return; }

    if (action === 'lt-toggle') {
      const t = state.leaveTypes.find(x => x.code === el.dataset.code);
      if (t) {
        t.active = el.checked;
        audit('POLICY_UPDATE', 'POLICY', 'leave_types/' + t.code, t.code + (t.active ? ' activated' : ' deactivated'));
        toast(t.code + (t.active ? ' activated' : ' deactivated'));
      }
    }
  });

  document.addEventListener('input', event => {
    if (event.target.id === 'applyReason') {
      state.draft.reason = event.target.value;
      $('charCount').textContent = event.target.value.length;
    }
    if ((event.target.dataset && event.target.dataset.action === 'req-search') || event.target.id === 'reqSearch') {
      state.reqSearch = event.target.value;
      renderRequests();
    }
    if (event.target.id === 'ledgerEmp') {
      state.ledgerQuery = event.target.value;
      state.ledgerOpen = true;
      renderLedger();
    }
  });

  document.addEventListener('focusin', event => {
    if (event.target.id === 'ledgerEmp') {
      state.ledgerQuery = '';
      state.ledgerOpen = true;
      renderLedger();
      requestAnimationFrame(() => event.target.select());
    }
  });

  document.addEventListener('focusout', event => {
    if (event.target.id !== 'ledgerEmp') return;
    setTimeout(() => {
      const list = $('ledgerEmpList');
      if (document.activeElement === $('ledgerEmp')) return;
      if (list && list.contains(document.activeElement)) return;
      state.ledgerOpen = false;
      renderLedger();
    }, 120);
  });

  document.addEventListener('keydown', event => {
    if (event.target.id === 'ledgerEmp') {
      if (event.key === 'Enter') {
        const list = $('ledgerEmpList');
        const first = list && !list.hidden ? list.querySelector('.emp-option') : null;
        if (first) { event.preventDefault(); first.click(); }
      } else if (event.key === 'Escape') {
        state.ledgerOpen = false;
        renderLedger();
      }
    }
    if (event.key === 'Escape' && $('modalRoot').innerHTML) closeModal();
  });

  renderDepartmentFilters();
}
