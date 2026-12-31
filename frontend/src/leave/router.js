/* router.js — screen navigation, role-based access and rendering. */

import { state, $, initial, pendingQueue } from './core.js';
import { updateNotifDot as syncNotifDot } from './api.js';
import { renderDashboard } from './dashboard.js';
import { renderApply } from './apply.js';
import { renderRequests } from './requests.js';
import { renderInbox } from './inbox.js';
import { renderCalendar } from './calendar.js';
import { renderLeaveTypes, renderWorkflow, renderHolidays, renderLedger, renderReports, renderAudit } from './admin.js';

export const TITLES = {
  dashboard: 'Dashboard', apply: 'Apply Leave', requests: 'My Requests', calendar: 'Team Calendar',
  inbox: 'Approval Inbox', leavetypes: 'Leave Types & Policy', workflow: 'Approval Workflow',
  holidays: 'Holiday Calendar', ledger: 'Balance Ledger', reports: 'Reports', audit: 'Audit Trail'
};

export const ALLOWED = {
  boss: ['dashboard', 'apply', 'requests', 'calendar', 'inbox', 'reports', 'audit'],
  hr_admin: ['dashboard', 'apply', 'requests', 'calendar', 'inbox', 'leavetypes', 'workflow', 'holidays', 'ledger', 'reports', 'audit'],
  manager: ['dashboard', 'apply', 'requests', 'calendar', 'inbox'],
  staff: ['dashboard', 'apply', 'requests', 'calendar'],
  intern: ['dashboard', 'apply', 'requests', 'calendar']
};

export function navigate(screen) {
  const allowed = ALLOWED[state.role] || ALLOWED.staff;
  const target = allowed.includes(screen) ? screen : 'dashboard';
  state.screen = target;
  document.querySelectorAll('.screen').forEach(el => el.classList.toggle('active', el.id === 'scr-' + target));
  document.querySelectorAll('.nav-item').forEach(el => el.classList.toggle('active', el.dataset.screen === target));
  const title = $('topTitle');
  if (title) title.textContent = TITLES[target];
  const sidebar = $('sidebar');
  if (sidebar) sidebar.classList.remove('open');
  renderAll();
  window.dispatchEvent(new CustomEvent('leave:screen', { detail: { role: state.role, screen: target } }));
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

export function applyRole() {
  const p = state.user || {};
  const avatar = $('avatar');
  if (avatar) avatar.textContent = initial(state.me || p.full_name || '?');
  const deptEl = $('topDept');
  if (deptEl) deptEl.textContent = p.department_name || '—';
  const roleEl = $('topRole');
  if (roleEl) roleEl.textContent = p.position_title || state.role;

  document.querySelectorAll('[data-roles]').forEach(el => {
    const roles = el.dataset.roles.split(',');
    el.style.display = roles.includes(state.role) ? '' : 'none';
  });

  const dashTitle = $('dashTitle'), dashSub = $('dashSub');
  if (dashTitle) {
    if (state.role === 'boss') {
      dashTitle.textContent = 'Boss Overview';
      dashSub.textContent = 'Leave operations across all departments · 2026.';
    } else if (state.role === 'hr_admin') {
      dashTitle.textContent = 'HR Overview';
      dashSub.textContent = 'Leave operations across all departments · 2026.';
    } else if (state.role === 'manager') {
      dashTitle.textContent = 'Team leave overview';
      dashSub.textContent = 'Your ' + (p.department_name || 'department') + ' approvals and team leave at a glance.';
    } else {
      dashTitle.textContent = 'Leave overview';
      dashSub.textContent = 'Your ' + (p.department_name || 'department') + ' leave overview for 2026.';
    }
  }
  navigate(state.screen);
}

export function renderAll() {
  renderDashboard();
  if (state.screen === 'apply') renderApply();
  if (state.screen === 'requests') renderRequests();
  if (state.screen === 'inbox') renderInbox();
  if (state.screen === 'calendar') renderCalendar();
  if (state.screen === 'leavetypes') renderLeaveTypes();
  if (state.screen === 'workflow') renderWorkflow();
  if (state.screen === 'holidays') renderHolidays();
  if (state.screen === 'ledger') renderLedger();
  if (state.screen === 'reports') renderReports();
  if (state.screen === 'audit') renderAudit();
  const count = $('navInboxCount');
  if (count) count.textContent = String(pendingQueue(state.role).length);
  syncNotifDot();
}
