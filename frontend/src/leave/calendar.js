/* calendar.js — approved-only team calendar, department filter and side lists. */

import {
  state, $, esc, TYPE_INFO, DEPARTMENTS, fmt, fmtDays, iso, TODAY,
  isPH, phName, isWeekend, deptScope, isGlobalRole
} from './core.js';

export function deptOptions(current, allowAll = true) {
  return (allowAll ? '<option value="all">All departments</option>' : '') + DEPARTMENTS.map(d =>
    '<option value="' + esc(d) + '"' + (current === d ? ' selected' : '') + '>' + esc(d) + '</option>'
  ).join('');
}

export function renderDepartmentFilters() {
  const allowAll = isGlobalRole();
  const cal = $('calDept');
  if (cal) {
    // Non-global roles only ever see their own department, so the filter
    // would be a no-op control. Hide it instead of letting it look active.
    cal.style.display = allowAll ? '' : 'none';
    cal.innerHTML = deptOptions(state.calDept, allowAll);
  }
  const rep = $('repDept');
  if (rep) rep.innerHTML = deptOptions(state.repDept, allowAll);
}

function inCalendarScope(r) {
  const dept = isGlobalRole() ? state.calDept : deptScope();
  return dept === 'all' || r.dept === dept;
}

export function renderCalendar() {
  const title = $('calTitle');
  if (!title) return;
  renderDepartmentFilters();

  const month = state.calMonth;
  const y = month.getFullYear(), mo = month.getMonth();
  const monthLabel = month.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
  title.textContent = monthLabel;
  $('calInfoMonth').textContent = monthLabel;

  const monthStart = iso(new Date(y, mo, 1));
  const monthEnd = iso(new Date(y, mo + 1, 0));
  const first = new Date(y, mo, 1);
  const offset = (first.getDay() + 6) % 7;
  const start = new Date(y, mo, 1 - offset);
  let html = '';

  for (let i = 0; i < 42; i++) {
    const d = new Date(start);
    d.setDate(start.getDate() + i);
    const key = iso(d);
    const out = d.getMonth() !== mo;
    const ph = isPH(key);
    let events = '';
    state.requests.filter(r => r.status === 'APPROVED' && r.start <= key && r.end >= key && inCalendarScope(r))
      .slice(0, 3)
      .forEach(r => {
        events += '<div class="cal-ev ap" data-action="detail" data-id="' + r.id +
          '" title="' + esc(r.owner + ' · ' + TYPE_INFO[r.type].name + ' · ' + fmt(r.start) + ' – ' + fmt(r.end)) +
          '">' + r.type + ' ' + esc(r.owner.split(' ')[0]) + '</div>';
      });
    html += '<div class="cal-cell ' + (out ? 'out' : '') + ' ' + (isWeekend(d) ? 'we' : '') + '">' +
      '<div class="dnum"><span>' + d.getDate() + '</span>' +
      (key === iso(TODAY) ? '<span class="pill" style="padding:0 5px;font-size:9px">Today</span>' : '') + '</div>' +
      (ph ? '<div class="ph" title="' + esc(phName(key)) + '">' + esc(phName(key)) + '</div>' : '') +
      events + '</div>';
  }
  $('calGrid').innerHTML = html;

  const holidays = state.holidays.filter(h => h.date >= monthStart && h.date <= monthEnd)
    .sort((a, b) => a.date.localeCompare(b.date));
  $('calHolidayList').innerHTML = holidays.length ? holidays.map(h =>
    '<div class="side-item ph"><i class="side-dot"></i><div><b>' + esc(h.name) + '</b>' +
    '<span>' + fmt(h.date, { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + ' · ' + esc(h.source) + '</span>' +
    (h.repl && h.repl !== '—' ? '<span>Replacement: ' + esc(h.repl) + '</span>' : '') + '</div></div>'
  ).join('') : '<div class="side-empty">No public holidays this month.</div>';

  const leave = state.requests.filter(r => r.status === 'APPROVED' && r.start <= monthEnd && r.end >= monthStart && inCalendarScope(r))
    .sort((a, b) => a.start.localeCompare(b.start));
  $('calLeaveList').innerHTML = leave.length ? leave.map(r =>
    '<div class="side-item leave" data-action="detail" data-id="' + r.id + '" style="cursor:pointer"><i class="side-dot"></i><div>' +
    '<b>' + esc(r.owner) + ' · ' + r.type + '</b>' +
    '<span>' + fmt(r.start) + ' – ' + fmt(r.end) + ' · ' + fmtDays(r.days) + ' day(s)</span>' +
    '<span>' + esc(r.dept || '—') + ' · ' + esc(TYPE_INFO[r.type].name) + '</span></div></div>'
  ).join('') : '<div class="side-empty">No approved leave this month.</div>';
}
