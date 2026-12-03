<script setup>
import { ref, computed, onMounted } from 'vue';
import api, { setApiToken, clearApiToken } from './services/api';
import StaffView from './modules/staff/StaffView.vue';
import LeaveView from './modules/leave/LeaveView.vue';
import AttendanceView from './modules/attendance/AttendanceView.vue';
import ClaimView from './modules/claim/ClaimView.vue';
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
const isHR = computed(() => roleCode.value === 'HR_ADMIN');
const isManager = computed(() => roleCode.value === 'MANAGER');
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

function notify(msg) {
  toastMsg.value = msg;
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
    currentUser.value = res.data.user;
    setApiToken(res.data.token);
    activeView.value = 'dashboard';
    await loadSystemData();
    notify(`Welcome back, ${preferredName.value}! You are signed in as ${currentUser.value.role_name}.`);
  } catch (err) {
    loginError.value = err.response?.data?.message || 'Sign in failed. Please try again.';
  }
}

function signOut() {
  currentUser.value = null;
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

  <div id="toast" :class="{ show: !!toastMsg }">{{ toastMsg }}</div>
</template>
