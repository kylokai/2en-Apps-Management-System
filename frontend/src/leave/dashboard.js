/* dashboard.js — role-aware overview cards and approval queue. */

import {
  state, $, esc, ico, TYPE_INFO, allCodes, fmt, fmtDays, iso, TODAY,
  statusTag, upcomingPH, pendingQueue, isGlobalRole,
  leaveColorKey, leaveColorStyle, leaveTypeLabel, leaveTypeName
} from './core.js';

export function renderDashboard() {
  const balance = state.balances[state.me] || {};
  const person = state.user || {};
  const probation = !!person.probation;
  $('balanceCards').innerHTML = ['AL', 'MC', 'EL', 'RL', 'PL', 'ML', 'CL', 'HL'].map(c => {
    const info = TYPE_INFO[c];
    const value = balance[c] || 0;
    const locked = c === 'AL' && probation;
    const used = c === 'AL' ? Number(person.al_used || 0) : c === 'MC' ? 2 : 0;
    const total = c === 'AL' ? Number(person.al_accrued || 0) : (value + used);
    const pct = total ? Math.round(value / total * 100) : 0;
    const hasEnt = ['AL', 'MC', 'PL', 'ML', 'CL', 'HL'].includes(c);
    const meta = locked
      ? 'Locked during probation — accrues from month 7'
      : (hasEnt ? 'of ' + fmtDays(total) + ' days entitlement' : (c === 'RL' ? 'Expires in 6 months' : 'Company benefit'));
    return '<div class="card balance-card' + (locked ? ' locked' : '') + '"' + (locked ? ' title="Annual Leave is locked during probation."' : '') + '><div class="code leave-color-code" data-leave-color="' + esc(leaveColorKey(c)) + '" style="' + leaveColorStyle(c) + '">' + esc(leaveTypeLabel(c)) + '</div><div class="name">' + esc(info.name) + '</div>' +
      '<div class="num">' + fmtDays(value) + '<small> days</small></div>' +
      '<div class="bar"><i style="--bar-w:' + (locked ? 0 : pct) + '%;background:' + info.color + '"></i></div>' +
      '<div class="meta">' + meta + '</div></div>';
  }).join('');

  const mine = state.requests.filter(r => r.owner === state.me);
  const myPending = mine.filter(r => r.status === 'PENDING').length;
  const myApproved = mine.filter(r => r.status === 'APPROVED').length;
  const dept = state.user.department_code;
  const deptRequests = state.requests.filter(r => r.dept === dept);
  const onLeaveToday = state.requests.filter(r => r.status === 'APPROVED' && iso(TODAY) >= r.start && iso(TODAY) <= r.end &&
    (isGlobalRole() || r.dept === dept)).length;

  let stats;
  if (isGlobalRole()) {
    const liability = Object.values(state.balances).reduce((a, x) => a + (x.AL || 0), 0);
    stats = [
      ['pending', 'inbox', pendingQueue(state.role).length, 'Awaiting your decision'],
      ['g', 'ledger', fmtDays(liability), 'AL liability (days)'],
      ['c', 'cal', onLeaveToday, 'On leave today']
    ];
  } else if (state.role === 'manager') {
    stats = [
      ['y', 'inbox', pendingQueue('manager').length, 'Requests to review'],
      ['', 'cal', deptRequests.filter(r => r.status === 'APPROVED' && iso(TODAY) >= r.start && iso(TODAY) <= r.end).length, 'Team on leave today'],
      ['g', 'check', deptRequests.filter(r => r.status === 'APPROVED').length, 'Team approved (2026)']
    ];
  } else {
    stats = [
      ['y', 'clock', myPending, 'Pending requests'],
      ['g', 'check', myApproved, 'Approved in 2026'],
      ['', 'cal', fmtDays(balance.AL || 0), 'Annual leave left']
    ];
  }
  $('dashStats').innerHTML = stats.map(s =>
    '<div class="card stat"><div class="ico ' + s[0] + '">' + ico(s[1]) + '</div><div><b>' + s[2] + '</b><span>' + s[3] + '</span></div></div>'
  ).join('');

  const recent = state.role === 'boss' || state.role === 'hr_admin'
    ? state.requests
    : state.role === 'manager' ? deptRequests : mine;
  $('dashRecent').innerHTML = recent.length
    ? recent.slice(0, 4).map(r =>
        '<div class="mini-row"><div class="grow"><b>' + esc(r.owner) + '</b><span>' + esc(leaveTypeName(r.type)) + ' · ' + fmt(r.start) + ' – ' + fmt(r.end) + ' · ' + fmtDays(r.days) + 'd</span></div>' + statusTag(r.status) + '</div>'
      ).join('')
    : '<div class="empty">No requests yet.</div>';

  const ph = upcomingPH();
  let side = '<div class="card"><div class="card-head"><h3>Next public holiday</h3>' + ico('globe') + '</div>' +
    '<div class="notice"><div><b>' + esc(ph.name) + '</b><br><span class="tiny">' +
    (ph.date ? fmt(ph.date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : '—') + ' · ' + esc(ph.state) + '</span></div></div>' +
    '<div class="notice warn mt16">' + ico('info') + '<div>Public holidays inside an AL period are <b>not deducted</b> from your balance.</div></div></div>';

  if (state.role === 'boss' || state.role === 'hr_admin' || state.role === 'manager') {
    const queue = pendingQueue(state.role);
    side += '<div class="card mt16"><div class="card-head"><h3>Approval queue</h3><span class="link" data-action="goto" data-screen="inbox">Open inbox →</span></div>' +
      '<div class="stat"><div class="ico y">' + ico('inbox') + '</div><div><b>' + queue.length + '</b><span>Waiting for your decision</span></div></div></div>';
  }
  if (!isGlobalRole()) {
    side += '<div class="card mt16"><div class="card-head"><h3>Your department</h3><span class="pill soft-accent">' + esc(state.user.department_name || '') + '</span></div>' +
      '<div class="notice"><div><b>' + esc(state.user.position_title || '') + '</b><br><span class="tiny">Reporting to ' + esc(state.user.manager_name || '—') + '</span></div></div></div>';
  }
  $('dashSide').innerHTML = side;
}
