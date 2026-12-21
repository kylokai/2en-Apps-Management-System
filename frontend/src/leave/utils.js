import { leaveColorInfo, fmt, fmtDays, esc } from './core.js';

export function leaveTypeName(value) {
  return leaveColorInfo(value).name;
}

export function renderLeaveBreakdown(lines) {
  const list = Array.isArray(lines) ? lines : [];
  if (!list.length) return '<span class="muted tiny">No days in range.</span>';
  if (list.length <= 7) {
    return list.map(dayChip).join('');
  }
  const byMonth = [];
  const map = new Map();
  list.forEach(l => {
    const raw = String((l && l.date) || '');
    const d = new Date(raw + 'T00:00:00');
    if (isNaN(d.getTime())) return;
    const key = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    if (!map.has(key)) {
      const item = { key, year: d.getFullYear(), month: d.getMonth(), label: fmtMonth(d), days: [] };
      map.set(key, item);
      byMonth.push(item);
    }
    map.get(key).days.push({ ...l, date: raw });
  });
  if (!byMonth.length) return '<div class="breakdown" style="display:flex;flex-wrap:wrap;gap:8px">' + list.map(dayChip).join('') + '</div>';
  const legend = '<div class="breakdown-legend" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:2px 0 10px;font-size:11px;color:var(--text-2)">' +
    '<span style="display:inline-flex;align-items:center;gap:5px"><i style="width:10px;height:10px;border-radius:3px;background:#2f7df6;display:inline-block"></i>Working day</span>' +
    '<span style="display:inline-flex;align-items:center;gap:5px"><i style="width:10px;height:10px;border-radius:3px;background:#d7dde3;display:inline-block"></i>Weekend</span>' +
    '<span style="display:inline-flex;align-items:center;gap:5px"><i style="width:10px;height:10px;border-radius:3px;background:#f2c94c;display:inline-block"></i>Public holiday</span>' +
  '</div>';
  const cards = byMonth.map(m => monthCard(m)).join('');
  return '<div style="width:100%;min-width:0">' + legend + '<div class="breakdown-months" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;width:100%;min-width:0">' + cards + '</div></div>';
}

function dayChip(l) {
  const suffix = l && l.kind === 'ph' ? ' · PH' : l && l.kind === 'we' ? ' · WE' : '';
  const date = l && l.date ? fmt(l.date) : '-';
  const weight = l && l.weight ? fmtDays(l.weight) + 'd' : '0d';
  return '<span class="chip ' + ((l && l.kind) || '') + '" title="' + esc((l && l.label) || '') + '">' + date + ' · ' + weight + suffix + '</span>';
}

function fmtMonth(d) {
  try { return d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }); } catch { return 'Month'; }
}
function fmtShort(iso) {
  try {
    const d = new Date(String(iso || '') + 'T00:00:00');
    if (isNaN(d.getTime())) return String(iso || '-');
    return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
  } catch { return String(iso || '-'); }
}

function monthCard(m) {
  const first = new Date(m.year, m.month, 1);
  const last = new Date(m.year, m.month + 1, 0);
  const startIdx = (first.getDay() + 6) % 7; // Mon=0
  const totalDays = last.getDate();
  const byDate = new Map(m.days.map(d => [d.date, d]));
  const cells = [];
  for (let i = 0; i < startIdx; i++) cells.push('<span class="mc-cell empty" style="' + cellBase() + '"></span>');
  for (let day = 1; day <= totalDays; day++) {
    const iso = m.key + '-' + String(day).padStart(2, '0');
    const info = byDate.get(iso);
    const d = new Date(iso + 'T00:00:00');
    const weekend = d.getDay() === 0 || d.getDay() === 6;
    let bg = 'transparent', color = weekend ? '#b7c2cc' : '#c8d2da', border = '1px solid transparent', fw = '500', opacity = '1';
    let title = iso;
    if (info) {
      const session = info.weight === 0.5 ? (String(info.label || '').toLowerCase().includes('morning') ? '0.5d AM' : String(info.label || '').toLowerCase().includes('afternoon') ? '0.5d PM' : '0.5d') : '1d';
      if (info.kind === 'ph') { bg = '#fbe7a1'; color = '#8a6500'; border = '1px solid #f2d16d'; fw = '700'; title = fmtShort(iso) + ' · Public holiday (not deducted)'; }
      else if (info.kind === 'we') { bg = '#e7ebef'; color = '#6b7b86'; border = '1px solid #d8e0e6'; fw = '700'; title = fmtShort(iso) + ' · Weekend leave (' + session + ')'; }
      else { bg = '#dcebff'; color = '#1f63d1'; border = '1px solid #b9d6ff'; fw = '700'; title = fmtShort(iso) + ' · Working leave (' + session + ')'; }
    } else if (weekend) {
      color = '#bfc9d1';
    }
    cells.push('<span class="mc-cell" title="' + esc(title) + '" style="' + cellBase() + 'background:' + bg + ';color:' + color + ';border:' + border + ';font-weight:' + fw + ';opacity:' + opacity + '">' + day + '</span>');
  }
  while (cells.length % 7 !== 0) cells.push('<span class="mc-cell empty" style="' + cellBase() + '"></span>');
  const leaveDays = m.days.filter(d => (d.weight || 0) > 0);
  const sumDays = leaveDays.reduce((a, b) => a + (Number(b.weight) || 0), 0);
  const rangeStart = fmtShort(m.days[0].date);
  const rangeEnd = fmtShort(m.days[m.days.length - 1].date);
  const head = ['M','T','W','T','F','S','S'].map(x => '<span style="text-align:center;font-size:10px;color:#8a96a1;font-weight:700;padding:2px 0">' + x + '</span>').join('');
  return '<div class="month-card" style="border:1px solid #e6ebef;border-radius:12px;padding:10px 10px 8px;background:#fff;min-width:0">' +
    '<div style="font-size:12px;font-weight:700;color:var(--text);margin-bottom:8px">' + esc(m.label) + '</div>' +
    '<div style="display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px;align-items:center">' + head + cells.join('') + '</div>' +
    '<div style="margin-top:8px;font-size:11px;color:var(--text-2)">' + fmtDays(sumDays) + ' day' + (sumDays === 1 ? '' : 's') + ' · ' + rangeStart + ' – ' + rangeEnd + '</div>' +
  '</div>';
}

function cellBase() {
  return 'display:flex;align-items:center;justify-content:center;min-width:0;height:28px;border-radius:7px;font-size:11px;line-height:1;';
}
