/* dashboard.js — role-aware overview cards and approval queue. */

import {
  state, $, esc, ico, TYPE_INFO, allCodes, fmt, fmtDays, dayUnit, iso, TODAY,
  statusTag, upcomingPH, pendingQueue, isGlobalRole,
  leaveColorKey, leaveColorStyle, leaveTypeLabel, leaveTypeName, carryInfo
} from './core.js';

export function renderDashboard() {
  const balance = state.balances[state.me] || {};
  const person = state.user || {};
  const probation = !!person.probation;
  const carry = carryInfo(null);
  $('balanceCards').innerHTML = ['AL', 'MC', 'EL', 'RL', 'PL', 'ML', 'CL', 'HL'].map(c => {
    const info = TYPE_INFO[c];
    const value = balance[c] || 0;
    const locked = c === 'AL' && probation;
    const used = c === 'AL' ? Number(person.al_used || 0) : c === 'MC' ? 2 : 0;
    const accrued = c === 'AL' ? Number(person.al_accrued || 0) : (value + used);
    const yearlyEntitlement = c === 'AL' ? Number(person.al_entitlement || 0) : (value + used);
    const pct = c === 'AL'
      ? (yearlyEntitlement ? Math.max(0, Math.min(100, (accrued / yearlyEntitlement) * 100)) : 0)
      : (accrued ? Math.max(0, Math.min(100, (value / accrued) * 100)) : 0);
    const hasEnt = ['AL', 'MC', 'PL', 'ML', 'CL', 'HL'].includes(c);
    let meta = locked
      ? 'Locked during probation - accrues from month 7'
      : (c === 'AL'
        ? (fmtDays(accrued) + ' accrued so far · ' + fmtDays(yearlyEntitlement) + ' ' + dayUnit(yearlyEntitlement) + ' yearly entitlement')
        : (hasEnt ? 'of ' + fmtDays(yearlyEntitlement) + ' ' + dayUnit(yearlyEntitlement) + ' entitlement' : (c === 'RL' ? 'Expires in 6 months' : 'Company benefit')));
    if (c === 'AL' && Number(carry.days || 0) > 0) {
      const remaining = Number(carry.available || 0);
      const fromYear = Number(carry.from_year || 0);
      const toYear = Number(carry.to_year || (fromYear ? fromYear + 1 : 0));
      const month = TODAY.getMonth() + 1;
      const year = TODAY.getFullYear();
      const inWindow = toYear > 0 && year === toYear && month >= 1 && month <= 3;
      const pastWindow = toYear > 0 && (year > toYear || (year === toYear && month > 3));
      let carryNote = '';
      let carryStyle = 'margin-top:4px;font-size:11px;font-weight:500;line-height:1.3;';
      let carryTitle = '';
      if (remaining <= 0) {
        carryNote = 'Carry (' + esc(String(fromYear)) + ') used up';
        carryStyle += 'color:#6B7280;';
      } else if (inWindow) {
        carryNote = '+' + fmtDays(remaining) + ' carry (' + esc(String(fromYear)) + ') · Exp 31 Mar ' + esc(String(toYear));
        carryStyle += 'color:var(--green);';
      } else if (pastWindow) {
        carryNote = fmtDays(remaining) + ' carry (' + esc(String(fromYear)) + ') · Expired';
        carryStyle += 'color:#B91C1C;';
        carryTitle = 'Expired on 31 Mar ' + String(toYear);
      } else {
        carryNote = '+' + fmtDays(remaining) + ' carry (' + esc(String(fromYear)) + ') · Exp 31 Mar ' + esc(String(toYear));
        carryStyle += 'color:var(--green);';
      }
      meta += '<div class="tiny" style="' + carryStyle + '"' + (carryTitle ? ' title="' + esc(carryTitle) + '"' : '') + '>' + carryNote + '</div>';
    }
    return '<div class="card balance-card' + (locked ? ' locked' : '') + '"' + (locked ? ' title="Annual Leave is locked during probation."' : '') + '><div class="code leave-color-code" data-leave-color="' + esc(leaveColorKey(c)) + '" style="' + leaveColorStyle(c) + '">' + esc(leaveTypeLabel(c)) + '</div><div class="name">' + esc(info.name) + '</div>' +
      '<div class="num">' + fmtDays(value) + '<small> ' + dayUnit(value) + '</small></div>' +
      '<div class="bar"><i style="--bar-w:' + (locked ? 0 : pct.toFixed(1)) + '%;background:' + info.color + '"></i></div>' +
      '<div class="meta">' + meta + '</div></div>';
  }).join('');

  const mine = state.requests.filter(r => r.owner === state.me);
  const myPending = mine.filter(r => r.status === 'PENDING').length;
  const myApproved = mine.filter(r => r.status === 'APPROVED').length;
  const dept = state.user.department_code;
  const deptRequests = state.requests.filter(r => r.dept === dept);
  const onLeaveToday = state.requests.filter(r => r.status === 'APPROVED' && iso(TODAY) >= r.start && iso(TODAY) <= r.end &&
    (isGlobalRole() || r.dept === dept)).length;

  const activeYear = TODAY.getFullYear();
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
      ['g', 'check', deptRequests.filter(r => r.status === 'APPROVED').length, 'Team approved (' + activeYear + ')']
    ];
  } else {
    stats = [
      ['y', 'clock', myPending, 'Pending requests'],
      ['g', 'check', myApproved, 'Approved in ' + activeYear],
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
