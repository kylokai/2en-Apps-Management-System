<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import api, { getAuthToken, setAuthToken, clearAuthToken } from './services/api';
import { ref, computed, onMounted } from 'vue';
import api, { setApiToken, clearApiToken } from './services/api';
import StaffView from './modules/staff/StaffView.vue';
import LeaveView from './modules/leave/LeaveView.vue';
import AttendanceView from './modules/attendance/AttendanceView.vue';
import ClaimView from './modules/claim/ClaimView.vue';
import { state, pendingQueue } from './leave/core.js';
import { ALLOWED, TITLES, navigate } from './leave/router.js';
import PayslipView from './modules/payroll/PayslipView.vue';
import AppIcon from './components/AppIcon.vue';
import DashboardView from './components/DashboardView.vue';
import StaffProfileView from './components/StaffProfileView.vue';
import ProfileAvatar from './components/ProfileAvatar.vue';
import {
  DEMO_LEAVES,
  DEMO_TODAY_LABEL,
  mockFor,
  preferredFor,
  roleClassFor,
} from './data/demoData';

const currentUser = ref(null);
const loginEmail = ref('aina.rahman@2enapps.my');
const loginPass = ref('demo1234');
const loginError = ref('');

const activeView = ref('dashboard');
const sidebarMin = ref(false);
const darkMode = ref(false);
const health = ref(null);
const staffList = ref([]);
const leaves = ref([]);
const selectedStaffId = ref(null);
const toastMsg = ref('');
const leaveExpanded = ref(false);
const leaveScreen = ref('dashboard');
const leaveInboxCount = ref(0);
const toastType = ref('info'); // 'success' | 'error' | 'warning' | 'info'

const toastStyle = computed(() => {
  const map = {
    success: { bg: '#ECFDF5', border: '#10B981', text: '#065F46' },
    error:   { bg: '#FEF2F2', border: '#EF4444', text: '#991B1B' },
    warning: { bg: '#FFFBEB', border: '#F59E0B', text: '#92400E' },
    info:    { bg: '#EFF6FF', border: '#3B82F6', text: '#1E40AF' }
  };
  const s = map[toastType.value] || map.info;
  return {
    position: 'fixed',
    bottom: '20px',
    right: '20px',
    backgroundColor: s.bg,
    color: s.text,
    border: '1.5px solid ' + s.border,
    borderLeft: '5px solid ' + s.border,
    padding: '12px 18px',
    borderRadius: '10px',
    fontSize: '13px',
    fontWeight: '600',
    maxWidth: '420px',
    boxShadow: '0 8px 24px rgba(15,23,42,0.16)',
    zIndex: 9999
  };
});

/* Global Notification Bell (Bar Luar) */
const notifications = ref([]);
const showNotif = ref(false);
const readNotifIds = ref([]);
const pendingOpenClaimId = ref(null);
const notifOpen = ref(false);
const subs = ref({ leave: true });

const demoAccounts = [
  { label: 'Owner / Boss', email: 'faisal@2enapps.my' },
  { label: 'HR Admin', email: 'aminah.osman@2enapps.my' },
  { label: 'Manager', email: 'wei.jian@2enapps.my' },
  { label: 'Staff', email: 'aina.rahman@2enapps.my' },
  { label: 'Intern', email: 'arif.kamal@2enapps.my' },
];

const roleCode = computed(() => currentUser.value?.role_code || 'STAFF');
const isBoss = computed(() => roleCode.value === 'OWNER_BOSS');
const isHR = computed(() => ['HR_ADMIN', 'HR_MANAGER', 'OWNER_BOSS'].includes(roleCode.value));
const isManager = computed(() => ['MANAGER', 'LINE_MANAGER'].includes(roleCode.value));
const canSeeDirectory = computed(() => isBoss.value || isHR.value || isManager.value);
const canSeePayslips = computed(() => isHR.value || roleCode.value === 'HR_MANAGER');

const employee = computed(() => currentUser.value?.employee || {});
const employeeNo = computed(() => employee.value.employee_no || '');
const fullName = computed(() => employee.value.full_name || 'Employee');
const preferredName = computed(() => preferredFor(currentUser.value));
const myRoleKeyClass = computed(() => mockFor(employeeNo.value)?.roleKey || roleClassFor(roleCode.value));
const isViewingOther = computed(() => (
  selectedStaffId.value !== null &&
  Number(selectedStaffId.value) !== Number(employee.value.id)
));

const navItems = computed(() => {
  const items = [
    { k: 'dashboard', t: 'Dashboard', i: 'grid', crumb: 'Home / Dashboard' },
    {
      k: 'attendance',
      t: isBoss.value ? 'Staff Attendance' : isManager.value ? 'Attendance & Team' : 'Attendance',
      i: 'clock',
      crumb: isBoss.value ? 'Workspace / Staff Attendance' : 'Workspace / Attendance',
    },
    {
      k: 'leave',
      t: isBoss.value ? 'Leave Requests' : isManager.value ? 'Leave & Team Requests' : 'Leave Application',
      i: 'calendar',
      crumb: isBoss.value ? 'Workspace / Leave Requests' : 'Workspace / Leave Application',
      children: [{ k: 'leave', t: 'Leave Overview' }, { k: 'calendar', t: 'Calendar' }],
    },
    { k: 'claim', t: 'Claim', i: 'receipt', crumb: 'Workspace / Claim' },
  ];
  if (canSeePayslips.value) {
    items.push({ k: 'payslips', t: 'Payslips', i: 'wallet', crumb: 'Core HR / Payslips' });
  }
  if (canSeeDirectory.value) {
    items.push({
      k: 'directory',
      t: isManager.value ? 'Team Directory' : 'Staff Directory',
      i: 'users',
      crumb: isManager.value ? 'Core HR / Team Directory' : 'Core HR / Staff Directory',
    });
  }
  items.push({ k: 'profile', t: 'Staff Profile', i: 'user', crumb: 'My Account / Staff Profile' });
  return items;
});

const pageMeta = computed(() => {
  if (activeView.value === 'profile' && isViewingOther.value) {
    return {
      title: 'Staff Profile',
      crumb: isManager.value ? 'Core HR / Team Directory / Staff Profile' : 'Core HR / Staff Directory / Staff Profile',
    };
  }
  const item = navItems.value.find((n) => n.k === activeView.value);
  return item ? { title: item.t, crumb: item.crumb } : { title: 'Dashboard', crumb: 'Home / Dashboard' };
});

const pendingLeaves = computed(() => {
  const rows = leaves.value.length ? leaves.value : DEMO_LEAVES;
  return rows.filter((l) => String(l.status || '').toLowerCase() === 'pending').length;
});

const leaveRoleByCode = {
  OWNER_BOSS: 'boss', HR_ADMIN: 'hr_admin', MANAGER: 'manager', STAFF: 'staff', INTERN: 'intern',
};
const leaveRole = computed(() => leaveRoleByCode[roleCode.value] || 'staff');
const leaveMenuItems = computed(() => (ALLOWED[leaveRole.value] || ALLOWED.staff).map((screen) => ({
  screen,
  label: screen === 'dashboard' ? 'Leave Overview' : TITLES[screen],
})));

function notify(msg) {
const unreadNotifications = computed(() =>
  notifications.value.filter(n => !readNotifIds.value.includes(n.id))
);

function loadReadNotifs() {
  const empId = currentUser.value?.employee?.id;
  if (!empId) {
    readNotifIds.value = [];
    return;
  }
  try {
    readNotifIds.value = JSON.parse(localStorage.getItem('claim_read_notifs_' + empId) || '[]');
  } catch {
    readNotifIds.value = [];
  }
}

async function fetchGlobalNotifications() {
  const empId = currentUser.value?.employee?.id;
  if (!empId) return;
  try {
    const res = await api.get('/claims', {
      params: { employee_id: empId, role_code: roleCode.value }
    });
    notifications.value = res.data.notifications || [];
  } catch {
    // Abaikan jika pelayan belum bersedia
  }
}

function formatNotifAction(label) {
  const map = {
    SUBMITTED: 'Submitted a new claim',
    RESUBMITTED: 'Resubmitted a claim',
    APPROVED_MANAGER: 'Approved by Manager',
    VERIFIED_HR: 'Verified by HR',
    APPROVED_HR: 'Approved by HR',
    PAID: 'Payment recorded',
    REJECTED: 'Claim declined',
    KIV: 'Claim placed on KIV'
  };
  return map[label] || label;
}

function formatShortDate(val) {
  if (!val) return '';
  const d = new Date(val);
  return Number.isNaN(d.getTime()) ? String(val).slice(0, 10) : d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

function openGlobalNotification(n) {
  const empId = currentUser.value?.employee?.id;
  if (empId && !readNotifIds.value.includes(n.id)) {
    readNotifIds.value.push(n.id);
    localStorage.setItem('claim_read_notifs_' + empId, JSON.stringify(readNotifIds.value));
  }
  showNotif.value = false;
  pendingOpenClaimId.value = n.claim_id;
  activeView.value = 'claim';
}

function clearAllGlobalNotifications() {
  const empId = currentUser.value?.employee?.id;
  if (!empId) return;
  readNotifIds.value = Array.from(new Set([...readNotifIds.value, ...notifications.value.map(n => n.id)]));
  localStorage.setItem('claim_read_notifs_' + empId, JSON.stringify(readNotifIds.value));
}

function notify(msg, explicitType = null) {
  toastMsg.value = msg;
  if (explicitType) {
    toastType.value = explicitType;
  } else {
    const m = String(msg).toLowerCase();
    if (/(cannot|error|failed|exceed|invalid|mismatch|unauthorized|gagal|blocked|must match|required|please enter|please select|please click|deleted|declined)/.test(m)) {
      toastType.value = 'error';
    } else if (/(warning|duplicate|differs|kiv|skipped|not configured)/.test(m)) {
      toastType.value = 'warning';
    } else if (/(success|saved|submitted|approved|verified|recorded|scanned|selamat datang)/.test(m)) {
      toastType.value = 'success';
    } else {
      toastType.value = 'info';
    }
  }
  setTimeout(() => { toastMsg.value = ''; }, 3600);
  setTimeout(() => {
    toastMsg.value = '';
  }, 3200);
}

function fillDemo(email) {
  loginEmail.value = email;
  loginPass.value = 'demo1234';
  loginError.value = '';
}

async function signIn() {
  loginError.value = '';
  try {
    const res = await api.post('/login', { email: loginEmail.value, password: loginPass.value });
    setAuthToken(res.data.token);
    localStorage.setItem('hr_user', JSON.stringify(res.data.user));
    currentUser.value = res.data.user;
    localStorage.setItem('auth_email', currentUser.value.email);
    setApiToken(res.data.token);
    activeView.value = 'dashboard';
    loadReadNotifs();
    await loadSystemData();
    await fetchGlobalNotifications();
    notify(`Selamat datang, ${currentUser.value.employee?.full_name || currentUser.value.email}!`);
    notify(`Welcome back, ${preferredName.value}! You are signed in as ${currentUser.value.role_name}.`);
  } catch (err) {
    loginError.value = err.response?.data?.message || 'Sign in failed. Please try again.';
  }
}

function signOut() {
  localStorage.removeItem('auth_email');
  clearAuthToken();
  localStorage.removeItem('hr_user');
  currentUser.value = null;
  activeView.value = 'dashboard';
  notifications.value = [];
  showNotif.value = false;
  clearApiToken();
  notifOpen.value = false;
}

function go(view) {
  activeView.value = view === 'calendar' ? 'leave' : view;
  if (activeView.value === 'profile') selectedStaffId.value = employee.value.id || null;
  notifOpen.value = false;
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function openMyProfile() {
  selectedStaffId.value = employee.value.id || null;
  activeView.value = 'profile';
  notifOpen.value = false;
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function openStaffProfile(id) {
  selectedStaffId.value = id;
  activeView.value = 'profile';
  notifOpen.value = false;
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function openExpiryProfile() {
  const aina = staffList.value.find((s) => s.employee_no === 'EMP-2026-0042');
  openStaffProfile(aina?.id || 4);
}

function isNavActive(item) {
  if (item.k === 'profile') return activeView.value === 'profile' && !isViewingOther.value;
  if (item.k === 'directory') return activeView.value === 'directory' || (activeView.value === 'profile' && isViewingOther.value);
  return activeView.value === item.k;
}

function toggleSub(key) {
  subs.value[key] = subs.value[key] === false;
}

function toggleSidebar() {
  sidebarMin.value = !sidebarMin.value;
  try {
    localStorage.setItem('hrSidebarMin', sidebarMin.value ? '1' : '0');
  } catch (e) {
    // Ignore storage failures.
  }
  notify(sidebarMin.value ? 'Sidebar minimised' : 'Sidebar expanded');
}

function toggleDark() {
  darkMode.value = !darkMode.value;
  document.body.classList.toggle('dark', darkMode.value);
  try {
    localStorage.setItem('hrDark', darkMode.value ? '1' : '0');
  } catch (e) {
    // Ignore storage failures.
  }
  notify(darkMode.value ? 'Dark mode enabled' : 'Light mode enabled');
}

function toggleNotifs() {
  notifOpen.value = !notifOpen.value;
}

function photoChanged(fileName) {
  notify(`Profile picture updated: ${fileName}.`);
}

function syncLeaveNav(event) {
  const detail = event.detail || {};
  if (detail.screen) leaveScreen.value = detail.screen;
  leaveInboxCount.value = pendingQueue(leaveRole.value).length;
}

function goLeave(screen) {
  navigate(screen);
  leaveScreen.value = state.screen;
  leaveInboxCount.value = pendingQueue(leaveRole.value).length;
}

function openLeave(screen = 'dashboard') {
  leaveExpanded.value = true;
  activeView.value = 'leave';
  goLeave(screen);
}

function toggleLeaveMenu() {
  if (activeView.value !== 'leave') {
    openLeave('dashboard');
    return;
  }
  leaveExpanded.value = !leaveExpanded.value;
  goLeave('dashboard');
}

async function loadSystemData() {
  const [hRes, sRes, lRes] = await Promise.all([
    api.get('/health'),
    api.get('/staff'),
    api.get('/leaves').catch(() => ({ data: { data: [] } })),
  ]);
  health.value = hRes.data;
  staffList.value = sRes.data.data || [];
  leaves.value = lRes.data.data || [];
}

onMounted(async () => {
  if (getAuthToken()) {
    try {
      await api.get('/user');
      const storedUser = localStorage.getItem('hr_user');
      if (storedUser) currentUser.value = JSON.parse(storedUser);
    } catch {
      clearAuthToken();
      localStorage.removeItem('hr_user');
    }
  }
  await loadSystemData();
  window.addEventListener('leave:toggle-dark', toggleDark);
  window.addEventListener('leave:unauthorized', signOut);
  window.addEventListener('leave:ready', syncLeaveNav);
  window.addEventListener('leave:screen', syncLeaveNav);
});

onBeforeUnmount(() => {
  window.removeEventListener('leave:toggle-dark', toggleDark);
  window.removeEventListener('leave:unauthorized', signOut);
  window.removeEventListener('leave:ready', syncLeaveNav);
  window.removeEventListener('leave:screen', syncLeaveNav);
onMounted(() => {
  try {
    darkMode.value = localStorage.getItem('hrDark') === '1';
    sidebarMin.value = localStorage.getItem('hrSidebarMin') === '1';
  } catch (e) {
    darkMode.value = false;
    sidebarMin.value = false;
  }
  document.body.classList.toggle('dark', darkMode.value);
  loadSystemData();
});
</script>

<template>
  <!-- SKRIN 1: LOG MASUK EMEL -->
  <div v-if="!currentUser" style="display:flex;min-height:100vh">
  <div v-if="!currentUser" class="login-screen">
    <div style="width:44%;background:linear-gradient(155deg,#12265E,#173A8A 55%,#2456C7);color:#fff;padding:48px;display:flex;flex-direction:column;justify-content:space-between">
      <div style="display:flex;align-items:center;gap:12px">
        <img src="/logo.png" alt="Logo" style="width:42px;height:42px;border-radius:10px;background:#fff;padding:2px" onerror="this.style.display='none'" />
        <div>
          <div style="font-size:18px;font-weight:800">2en Apps Sdn. Bhd.</div>
          <div style="font-size:10px;letter-spacing:1.4px;color:#B9C9F0">HUMAN RESOURCE MANAGEMENT SYSTEM</div>
        </div>
      </div>
      <div>
        <h1 style="font-size:36px;line-height:1.15;margin-bottom:14px">People, managed with confidence.</h1>
        <p style="color:#C9D6F5">Satu ruang kerja bersepadu untuk profil staf, kehadiran, cuti dan tuntutan — bersambung terus ke Laravel &amp; MySQL.</p>
      </div>
      <div style="font-size:11px;color:#9FB4E8">© 2026 2en Apps Sdn. Bhd.</div>
    </div>

    <div style="flex:1;display:grid;place-items:center;padding:32px">
      <div style="width:100%;max-width:420px">
        <div style="font-size:11px;font-weight:800;color:var(--royal-600);letter-spacing:1.2px">SECURE STAFF ACCESS</div>
        <h2 style="margin:6px 0">Welcome back</h2>
        <p style="color:var(--silver-500);font-size:13px;margin-bottom:20px">Log masuk menggunakan emel kerja. Peranan anda dikesan automatik daripada pangkalan data.</p>
        <div style="margin-bottom:12px">
          <label class="lbl">Work email</label>
          <input class="input" v-model="loginEmail" type="email" />
        </div>
        <div style="margin-bottom:14px">
          <label class="lbl">Password</label>
          <input class="input" v-model="loginPass" type="password" />
        </div>
        <p v-if="loginError" style="color:var(--danger);font-size:12px">{{ loginError }}</p>
        <button class="btn btn-primary btn-block" style="padding:13px" @click="signIn">Sign in to workspace →</button>
        <div style="margin-top:18px;padding:12px;background:var(--royal-50);border:1px solid #D6E4FF;border-radius:10px;font-size:12px">
          <b>Akaun Demo (kata laluan: <code>demo1234</code>):</b>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:8px">
            <button v-for="acc in demoAccounts" :key="acc.email" class="btn btn-sm" style="flex-direction:column;align-items:flex-start" @click="fillDemo(acc.email)">
              <b>{{ acc.label }}</b>
              <small style="font-weight:400;color:var(--silver-500)">{{ acc.email }}</small>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- SKRIN 2: RUANG KERJA UTAMA -->
  <div v-else style="display:flex;min-height:100vh">
    <aside :style="{ width: sidebarMin ? '72px' : '250px' }" style="background:var(--sidebar-bg);color:#fff;display:flex;flex-direction:column;transition:width .2s;flex-shrink:0">
      <div style="height:70px;display:flex;align-items:center;justify-content:space-between;padding:0 16px;border-bottom:1px solid rgba(255,255,255,.14)">
        <div v-if="!sidebarMin" style="display:flex;align-items:center;gap:10px">
          <img src="/logo.png" alt="Logo" style="width:32px;height:32px;border-radius:8px;background:#fff" onerror="this.style.display='none'" />
          <div>
            <div style="font-size:13px;font-weight:800">2en Apps Sdn. Bhd.</div>
            <div style="font-size:9px;opacity:.75">HR MANAGEMENT</div>
          </div>
  <div v-else class="app-shell">
    <aside class="sidebar" :class="{ min: sidebarMin }">
      <div class="brand-bar">
        <img class="brand-logo" src="/logo.png" alt="2en Apps Sdn. Bhd. logo" />
        <div v-if="!sidebarMin" class="brand-txt">
          <div class="brand-name">2en Apps Sdn. Bhd.</div>
          <div class="brand-sub">HR MANAGEMENT SYSTEM</div>
        </div>
        <button class="mini-toggle" title="Minimise / expand sidebar" @click="toggleSidebar">
          <AppIcon name="menu" :size="14" />
        </button>
      </div>

      <nav style="flex:1;padding:14px 10px;display:flex;flex-direction:column;gap:4px">
        <button class="nav-btn" :class="{ active: activeView === 'dashboard' }" @click="activeView = 'dashboard'">▦ <span v-if="!sidebarMin">Dashboard</span></button>
        <button v-if="isHR" class="nav-btn" :class="{ active: activeView === 'attendance' }" @click="activeView = 'attendance'">◷ <span v-if="!sidebarMin">Attendance</span></button>
        <button class="nav-btn" :class="{ active: activeView === 'leave' }" @click="activeView = 'leave'">▤ <span v-if="!sidebarMin">{{ isBoss ? 'Leave Requests' : 'Leave Application' }}</span></button>
        <button class="nav-btn" :class="{ active: activeView === 'attendance' }" @click="activeView = 'attendance'">◷ <span v-if="!sidebarMin">Staff Attendance</span></button>
        <button class="nav-btn nav-item" :class="{ active: activeView === 'leave' }" @click="toggleLeaveMenu">
          <span>▤</span>
          <span v-if="!sidebarMin">{{ isBoss ? 'Leave Requests' : 'Leave Application' }}</span>
          <span v-if="!sidebarMin" class="nav-caret" :class="{ open: leaveExpanded }">⌄</span>
        </button>
        <Transition name="leave-menu">
          <div v-if="!sidebarMin && leaveExpanded" class="nav-sub">
            <button
              v-for="item in leaveMenuItems"
              :key="item.screen"
              class="nav-sub-item"
              :class="{ active: activeView === 'leave' && leaveScreen === item.screen }"
              @click="openLeave(item.screen)"
            >
              <span>{{ item.label }}</span>
              <span v-if="item.screen === 'inbox' && leaveInboxCount">{{ leaveInboxCount }}</span>
            </button>
          </div>
        </Transition>
        <button class="nav-btn" :class="{ active: activeView === 'claim' }" @click="activeView = 'claim'">▧ <span v-if="!sidebarMin">Claim</span></button>
        <button v-if="canSeeDirectory" class="nav-btn" :class="{ active: activeView === 'directory' }" @click="activeView = 'directory'">☰ <span v-if="!sidebarMin">Staff Directory</span></button>
        <button class="nav-btn" :class="{ active: activeView === 'profile' }" @click="activeView = 'profile'">◉ <span v-if="!sidebarMin">Staff Profile</span></button>
      <nav class="nav">
        <div class="nav-group">Workspace</div>
        <template v-for="item in navItems" :key="item.k">
          <div class="nav-item" :class="{ active: isNavActive(item) }" @click="go(item.k)">
            <AppIcon :name="item.i" :size="18" />
            <span v-if="!sidebarMin">{{ item.t }}</span>
            <AppIcon
              v-if="item.children && !sidebarMin"
              name="caret"
              :size="13"
              class="nav-caret"
              :class="{ open: subs[item.k] !== false }"
              @click.stop="toggleSub(item.k)"
            />
          </div>
          <div v-if="item.children && subs[item.k] !== false && !sidebarMin" class="nav-sub">
            <div
              v-for="child in item.children"
              :key="child.k"
              class="nav-sub-item"
              :class="{ active: activeView === child.k }"
              @click="go(child.k)"
            >
              {{ child.t }}
            </div>
          </div>
        </template>
      </nav>

      <div class="sidebar-foot">
        <div class="side-user">
          <ProfileAvatar :employee-key="employeeNo" :name="fullName" size="sm" :tone="myRoleKeyClass" />
          <div v-if="!sidebarMin">
            <div class="name">{{ preferredName }}</div>
            <div class="role">{{ currentUser.role_name }}</div>
          </div>
        </div>
        <button class="signout" @click="signOut">{{ sidebarMin ? '⎋' : 'Sign out' }}</button>
      </div>
    </aside>

    <div style="flex:1;display:flex;flex-direction:column;min-width:0">
      <header style="height:70px;background:var(--white);border-bottom:1px solid var(--silver-200);display:flex;align-items:center;justify-content:space-between;padding:0 24px">
        <div style="font-weight:800;font-size:15px">2en Apps HR Workspace</div>
        <div style="display:flex;align-items:center;gap:10px;position:relative">
          <span v-if="health" class="pill green">● API &amp; DB ({{ health.database }} · {{ health.total_employees }} staf)</span>

          <!-- LOCENG NOTIFIKASI DI BAR LUAR -->
          <button
            class="btn btn-sm"
            style="position:relative;display:inline-flex;align-items:center;gap:6px"
            title="Notifications"
            @click="showNotif = !showNotif"
          >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
              <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
            </svg>
            <span
              v-if="unreadNotifications.length"
              style="background:#dc2626;color:#fff;font-size:10px;font-weight:800;padding:1px 6px;border-radius:99px"
            >
              {{ unreadNotifications.length }}
            </span>
          </button>

          <!-- PANEL DROPDOWN NOTIFIKASI -->
          <div v-if="showNotif" class="global-notif-dropdown">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
              <strong style="font-size:13.5px">Notifications ({{ unreadNotifications.length }})</strong>
              <div style="display:flex;gap:6px;align-items:center">
                <button v-if="unreadNotifications.length" class="btn btn-sm" @click="clearAllGlobalNotifications">Clear all</button>
                <button class="btn btn-sm" @click="showNotif = false">✕</button>
              </div>
            </div>
            <p v-if="!unreadNotifications.length" style="color:var(--silver-500);font-size:12px;margin:8px 0">
              No new notifications.
            </p>
            <div
              v-for="n in unreadNotifications"
              :key="n.id"
              class="global-notif-item"
              @click="openGlobalNotification(n)"
            >
              <div>
                <strong>{{ isHR ? n.ref_no : n.owner_name }}</strong> · {{ formatNotifAction(n.action_label) }}
              </div>
              <div style="font-size:11px;color:var(--silver-500);margin-top:2px">
                {{ n.actor_name }} · {{ formatShortDate(n.created_at) }}
              </div>
            </div>
          </div>

          <button class="btn btn-sm" @click="toggleDark">{{ darkMode ? '☀ Light' : '☾ Dark' }}</button>
          <button @click="activeView = 'profile'" style="background:#1E4BB8;color:#fff;border:none;padding:7px 14px;border-radius:20px;font-weight:800;font-size:12.5px">
            {{ currentUser.employee?.full_name }}
    <div class="workspace">
      <header class="topbar">
        <button v-if="sidebarMin" class="icon-btn" title="Expand sidebar" @click="toggleSidebar">
          <AppIcon name="menu" :size="18" />
        </button>
        <div>
          <div class="topbar-title">{{ pageMeta.title }}</div>
          <div class="topbar-crumb">{{ pageMeta.crumb }}</div>
        </div>
        <div class="topbar-spacer"></div>
        <button class="icon-btn" :title="darkMode ? 'Switch to light mode' : 'Switch to dark mode'" @click="toggleDark">
          <AppIcon :name="darkMode ? 'sun' : 'moon'" :size="18" />
        </button>
        <div class="notif-wrap">
          <button class="icon-btn" title="Notifications" @click="toggleNotifs">
            <AppIcon name="bell" :size="18" />
            <span class="notif-dot"></span>
          </button>
          <div v-if="notifOpen" class="notif-panel">
            <h4>Notifications</h4>
            <div class="notif-item" @click="go('leave')">
              <span class="ni"><AppIcon name="calendar" :size="16" /></span>
              <div>
                <b>{{ pendingLeaves }} leave request{{ pendingLeaves === 1 ? '' : 's' }} awaiting decision</b>
                <small>Open Leave Requests to review</small>
              </div>
            </div>
            <div class="notif-item" @click="openExpiryProfile">
              <span class="ni"><AppIcon name="info" :size="16" /></span>
              <div>
                <b>Professional certificate expiring</b>
                <small>Aina Rahman · 15 Dec 2026</small>
              </div>
            </div>
            <div class="notif-foot">Demo notifications · updated {{ DEMO_TODAY_LABEL }}</div>
          </div>
        </div>
        <div
          class="profile-btn"
          role="button"
          tabindex="0"
          title="Open my profile &amp; details"
          @click="openMyProfile"
          @keydown.enter.prevent="openMyProfile"
          @keydown.space.prevent="openMyProfile"
        >
          <ProfileAvatar
            :employee-key="employeeNo"
            :name="fullName"
            size="md"
            :tone="myRoleKeyClass"
            editable
            @photo-changed="photoChanged"
          />
          <span class="pname">{{ preferredName }}</span>
        </div>
      </header>

      <main style="padding:24px;max-width:1280px;width:100%;margin:0 auto">
        <div v-if="activeView === 'dashboard'">
          <div style="background:linear-gradient(115deg,#12265E,#1E4BB8 60%,#3B73E8);color:#fff;padding:24px;border-radius:16px;margin-bottom:18px">
            <h2 style="margin:0 0 6px">Selamat kembali, {{ currentUser.employee?.full_name }} 👋</h2>
            <p style="margin:0;color:#CAD9F7">Peranan: {{ currentUser.role_name }} ({{ currentUser.employee?.employee_no }})</p>
          </div>
          <div class="card">
            <h3 style="margin-top:0">Akses Pantas Modul Pasukan</h3>
            <div :style="{ display: 'grid', gridTemplateColumns: isHR ? 'repeat(4,1fr)' : 'repeat(3,1fr)', gap: '12px' }">
              <button class="btn" style="justify-content:center;padding:18px" @click="activeView = 'profile'">1. Staff Profile</button>
              <button class="btn" style="justify-content:center;padding:18px" @click="activeView = 'leave'">2. Leave</button>
              <button v-if="isHR" class="btn" style="justify-content:center;padding:18px" @click="activeView = 'attendance'">3. Attendance</button>
              <button class="btn" style="justify-content:center;padding:18px" @click="activeView = 'claim'">{{ isHR ? '4. Claim' : '3. Claim' }}</button>
              <button class="btn" style="justify-content:center;padding:18px" @click="openLeave('dashboard')">2. Leave</button>
              <button class="btn" style="justify-content:center;padding:18px" @click="activeView = 'attendance'">3. Attendance</button>
              <button class="btn" style="justify-content:center;padding:18px" @click="activeView = 'claim'">4. Claim</button>
            </div>
          </div>
        </div>

        <StaffView
          v-else-if="activeView === 'profile' || activeView === 'directory'"
          :current-user="currentUser"
          :staff-list="staffList"
          :initial-mode="activeView"
          @refresh-staff="loadSystemData"
          @notify="notify"
        />
        <LeaveView v-else-if="activeView === 'leave'" />
        <AttendanceView v-else-if="activeView === 'attendance' && isHR" />
        <ClaimView v-else-if="activeView === 'claim'" />
        <AttendanceView v-else-if="activeView === 'attendance'" />
        <ClaimView
          v-else-if="activeView === 'claim'"
          :current-user="currentUser"
          :open-claim-id="pendingOpenClaimId"
          @clear-open-claim="pendingOpenClaimId = null"
          @refresh-notifs="fetchGlobalNotifications"
          @notify="notify"
        />
      <main class="content">
        <Transition name="view" mode="out-in">
          <DashboardView
            v-if="activeView === 'dashboard'"
            :current-user="currentUser"
            :staff-list="staffList"
            :leaves="leaves"
            :health="health"
            @open-profile="openMyProfile"
            @navigate="go"
          />
          <StaffView
            v-else-if="activeView === 'directory'"
            :current-user="currentUser"
            :staff-list="staffList"
            initial-mode="directory"
            @refresh-staff="loadSystemData"
            @notify="notify"
            @open-profile="openStaffProfile"
          />
          <StaffProfileView
            v-else-if="activeView === 'profile'"
            :current-user="currentUser"
            :staff-list="staffList"
            :initial-staff-id="selectedStaffId"
            @notify="notify"
            @open-my-profile="openMyProfile"
            @navigate-directory="go('directory')"
          />
          <PayslipView
            v-else-if="activeView === 'payslips'"
            :current-user="currentUser"
            :staff-list="staffList"
            @notify="notify"
          />
          <LeaveView v-else-if="activeView === 'leave'" />
          <AttendanceView v-else-if="activeView === 'attendance'" />
          <ClaimView v-else-if="activeView === 'claim'" />
        </Transition>
      </main>
    </div>
  </div>

  <div v-if="toastMsg" :style="toastStyle">
    {{ toastMsg }}
  </div>
</template>

<style scoped>
.nav-btn {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  background: transparent;
  border: none;
  color: rgba(255, 255, 255, 0.85);
  padding: 10px 12px;
  border-radius: 9px;
  font-size: 13px;
  font-weight: 700;
  text-align: left;
}
.nav-btn:hover, .nav-btn.active {
  background: rgba(255, 255, 255, 0.18);
  color: #fff;
}
.nav-sub {
  padding: 0 0 6px 42px;
  display: flex;
  flex-direction: column;
  gap: 1px;
}
.nav-sub-item {
  appearance: none;
  -webkit-appearance: none;
  background: transparent;
  border: none;
  border-left: 1px solid rgba(255, 255, 255, 0.18);
  border-radius: 7px;
  font-size: 12px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.72);
  padding: 6px 10px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  text-align: left;
  box-shadow: none;
}
.nav-sub-item:hover {
  color: #ffffff;
  background: rgba(255, 255, 255, 0.1);
}
.nav-sub-item.active {
  color: #ffffff;
  font-weight: 800;
  background: rgba(255, 255, 255, 0.16);
}
.leave-menu-enter-active, .leave-menu-leave-active {
  transition: max-height 0.18s ease-out, opacity 0.18s ease-out, transform 0.18s ease-out;
  overflow: hidden;
}
.leave-menu-enter-from, .leave-menu-leave-to {
  max-height: 0;
  opacity: 0;
  transform: translateY(-4px);
}
.leave-menu-enter-to, .leave-menu-leave-from {
  max-height: 420px;
  opacity: 1;
  transform: translateY(0);
}
</style>
.global-notif-dropdown {
  position: fixed;
  top: 64px;
  right: 24px;
  width: 350px;
  max-height: calc(100vh - 90px);
  overflow-y: auto;
  background: #ffffff;
  color: #0f172a;
  border: 1px solid #cbd5e1;
  border-radius: 12px;
  box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
  z-index: 1100;
  padding: 14px;
}
.global-notif-item {
  padding: 9px 10px;
  border-bottom: 1px solid #f1f5f9;
  border-radius: 7px;
  cursor: pointer;
  font-size: 12.5px;
}
.global-notif-item:hover {
  background: #f8fafc;
}
</style>
  <div id="toast" :class="{ show: !!toastMsg }">{{ toastMsg }}</div>
</template>
