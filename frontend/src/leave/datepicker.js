/* datepicker.js — custom calendar for the readonly leave date fields.
   Weekends and public holidays are disabled; end cannot precede start. */

import { state, $, esc, iso, parseISO, isPH, isWeekend, phName } from './core.js';


let picker = null;
let documentBound = false;
let activeInput = null;
let activeField = 'start';
let viewMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);


function fieldValue(field) {
  return field === 'start' ? state.draft.start : state.draft.end;
}

function disabledReason(date, key) {
  if (key < iso(new Date())) return 'Past date — not selectable';
  if (isWeekend(date)) return 'Weekend — not selectable';

  if (isPH(key)) return 'Public holiday — not selectable: ' + phName(key);
  if (activeField === 'end' && state.draft.start && key < state.draft.start) return 'End date cannot be before the start date';
  return '';
}

function pickerHTML() {
  const y = viewMonth.getFullYear();
  const mo = viewMonth.getMonth();
  const label = viewMonth.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
  const first = new Date(y, mo, 1);
  const offset = (first.getDay() + 6) % 7;
  const start = new Date(y, mo, 1 - offset);
  const selected = fieldValue(activeField);
  const today = iso(new Date());


  let days = '';
  for (let i = 0; i < 42; i++) {
    const d = new Date(start);
    d.setDate(start.getDate() + i);
    const key = iso(d);
    const out = d.getMonth() !== mo;
    const reason = disabledReason(d, key);
    const classes = ['dp-day'];
    if (out) classes.push('out');
    if (reason) classes.push('disabled');
    if (key === today) classes.push('today');
    if (key === selected) classes.push('selected');
    if (state.draft.start && state.draft.end && key >= state.draft.start && key <= state.draft.end) classes.push('in-range');

    days += '<button type="button" class="' + classes.join(' ') + '" data-dp-date="' + key + '"' +
      (reason ? ' disabled title="' + esc(reason) + '"' : ' title="' + esc(key) + '"') + '>' + d.getDate() + '</button>';
  }

  return '<div class="dp-head">' +
    '<button type="button" class="dp-nav" data-dp-nav="-1" aria-label="Previous month">&lt;</button>' +
    '<span class="dp-title">' + esc(label) + '</span>' +
    '<button type="button" class="dp-nav" data-dp-nav="1" aria-label="Next month">&gt;</button></div>' +

    '<div class="dp-week">' + ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(x => '<span>' + x + '</span>').join('') + '</div>' +
    '<div class="dp-grid">' + days + '</div>' +
    '<div class="dp-foot">Past dates, weekends, and public holidays are disabled. Half-day sessions deduct 0.5 day.</div>';

}

function render() {
  if (!picker) return;
  picker.innerHTML = pickerHTML();
}


function close() {
  if (picker) picker.remove();
  picker = null;
  activeInput = null;
}

function dispatch(field, key) {
  const input = $(field === 'start' ? 'applyStart' : 'applyEnd');
  if (field === 'start') state.draft.start = key;
  else state.draft.end = key;
  if (input) {
    input.value = key;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }
}

function pick(key) {
  if (activeField === 'start') {
    dispatch('start', key);
    if (state.draft.end && state.draft.end < key) dispatch('end', '');
  } else {
    dispatch('end', key);
  }
  close();
}

function open(input) {
  if (picker && activeInput === input) return;
  close();
  activeInput = input;
  activeField = input.id === 'applyEnd' ? 'end' : 'start';
  const current = fieldValue(activeField);
  const base = current ? parseISO(current) : new Date();

  viewMonth = new Date(base.getFullYear(), base.getMonth(), 1);

  picker = document.createElement('div');
  picker.className = 'datepicker';
  const host = input.closest('.dp-wrap') || input.parentElement;
  host.appendChild(picker);
  render();


  picker.addEventListener('click', event => {
    const nav = event.target.closest('[data-dp-nav]');
    if (nav) {
      viewMonth.setMonth(viewMonth.getMonth() + Number(nav.dataset.dpNav));
      render();
      return;
    }
    const day = event.target.closest('[data-dp-date]');
    if (day && !day.disabled) pick(day.dataset.dpDate);
  });
}

export function initDatePicker() {
  ['applyStart', 'applyEnd'].forEach(id => {
    const input = $(id);
    if (!input) return;
    input.addEventListener('click', () => open(input));
    input.addEventListener('focus', () => open(input));
    input.addEventListener('keydown', event => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        open(input);
      }
    });
  });

  if (documentBound) return;
  documentBound = true;
  document.addEventListener('mousedown', event => {
    if (!picker) return;
    if (picker.contains(event.target) || (activeInput && activeInput.contains(event.target))) return;
    close();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') close();
  });
}
