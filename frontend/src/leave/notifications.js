/* notifications.js — per-user notification popover. */

import { state, esc, ROLE_LABELS } from './core.js';
import { markAllNotificationsRead } from './api.js';

export function notifyRoleLabel() {
  if (!state.user) return 'Your account';
  return state.user.full_name || ROLE_LABELS[state.role] || 'Your account';
}

export function toggleNotif() {
  const old = document.querySelector('.notif-pop');
  if (old) { old.remove(); return; }

  const notes = state.notifications || [];
  const pop = document.createElement('div');
  pop.className = 'notif-pop';
  pop.innerHTML = '<div class="np-head"><span>Notifications · ' + esc(notifyRoleLabel()) + '</span>' +
    '<span class="link" data-action="notif-read">Mark all read</span></div>' +
    (notes.length ? notes.map(n => '<div class="np-item' + (n.is_read ? ' read' : '') + '"><i></i><div><b>' + esc(n.title) + '</b>' +
      '<span>' + esc(n.body) + '</span><span>' + esc(n.time) +
      (n.target_screen ? ' · <span class="link" data-action="notif-goto" data-screen="' + esc(n.target_screen) + '">Open</span>' : '') +
      '</span></div></div>').join('') : '<div class="np-empty">No notifications for your account.</div>');
  document.body.appendChild(pop);
}

export async function notifReadAll() {
  await markAllNotificationsRead();
}
