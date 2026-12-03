<script setup>
import { computed } from 'vue';
import AppIcon from './AppIcon.vue';
import ProfileAvatar from './ProfileAvatar.vue';
import logoUrl from '../../logo.png';
import {
  DEMO_LEAVES,
  DEMO_DATE_LABEL,
  DEMO_GREETING,
  activityFor,
  mockFor,
  preferredFor,
  roleClassFor,
  roleToneFor,
} from '../data/demoData';

const props = defineProps({
  currentUser: { type: Object, required: true },
  staffList: { type: Array, default: () => [] },
  leaves: { type: Array, default: () => [] },
  health: { type: Object, default: null },
});

const emit = defineEmits(['open-profile', 'navigate']);

const employee = computed(() => props.currentUser?.employee || {});
const demo = computed(() => mockFor(employee.value.employee_no || props.currentUser?.email) || {});
const roleCode = computed(() => props.currentUser?.role_code || 'STAFF');
const isBoss = computed(() => roleCode.value === 'OWNER_BOSS');
const isHR = computed(() => roleCode.value === 'HR_ADMIN');
const isManager = computed(() => roleCode.value === 'MANAGER');
const canSeeDirectory = computed(() => isBoss.value || isHR.value || isManager.value);

const fullName = computed(() => demo.value.name || employee.value.full_name || 'Employee');
const firstName = computed(() => preferredFor(props.currentUser));
const roleLabel = computed(() => demo.value.role || props.currentUser?.role_name || 'Staff');
const roleKeyClass = computed(() => demo.value.roleKey || roleClassFor(roleCode.value));
const roleTone = computed(() => roleToneFor(roleCode.value));
const employeeNo = computed(() => employee.value.employee_no || demo.value.id || '—');
const photoKey = computed(() => employee.value.employee_no || props.currentUser?.email);
const activity = computed(() => activityFor(employeeNo.value));

// The mockup uses a fixed demo date so the screen always matches the reference.
const greeting = DEMO_GREETING;
const todayLabel = DEMO_DATE_LABEL;

const allLeaves = computed(() => (props.leaves?.length ? props.leaves : DEMO_LEAVES));
const isPending = (leave) => String(leave.status || '').toLowerCase() === 'pending';
const pendingAll = computed(() => allLeaves.value.filter(isPending).length);
const pendingMine = computed(() =>
  allLeaves.value.filter((l) => Number(l.staff_id) === Number(employee.value.id) && isPending(l)).length,
);
const directReportIds = computed(() =>
  (props.staffList || [])
    .filter((s) => s.manager_name && s.manager_name === fullName.value)
    .map((s) => Number(s.id)),
);
const pendingTeam = computed(() =>
  allLeaves.value.filter((l) => directReportIds.value.includes(Number(l.staff_id)) && isPending(l)).length,
);
const teamCount = computed(() => {
  const staff = (props.staffList || []).filter((s) => s.employee_no !== 'OWNER-0001');
  return staff.length || 4;
});

const stripMeta = computed(() => {
  if (isBoss.value) {
    return [
      { label: 'Owner ID', value: employeeNo.value },
      { label: 'Entity', value: '2en Apps Sdn. Bhd.' },
      { label: 'Role', value: 'Company owner' },
    ];
  }
  const items = [{ label: 'Staff ID', value: employeeNo.value }];
  const department = employee.value.department_name || demo.value.department;
  const position = employee.value.position_title || demo.value.position;
  const manager = employee.value.manager_name || demo.value.manager;
  if (department) items.push({ label: 'Department', value: department });
  if (position) items.push({ label: 'Position', value: position });
  if (manager && manager !== '—') items.push({ label: 'Manager', value: manager });
  return items;
});

const stats = computed(() => {
  const leave = demo.value.leave || { annual: 0, annualTotal: 0 };
  const completeness = demo.value.completeness ?? 80;
  if (isBoss.value) {
    return [
      { label: 'Team members', value: teamCount.value, icon: 'users', tone: '', note: 'Staff, manager & intern to monitor' },
      { label: 'Pending leave', value: pendingAll.value, icon: 'calendar', tone: 'amber', note: 'Requests awaiting your decision' },
      { label: 'Present today', value: `${teamCount.value} / ${teamCount.value}`, icon: 'check', tone: 'green', note: 'Clock-in performance' },
      { label: 'Owner profile', value: `${completeness}<small style="font-size:14px">%</small>`, icon: 'user', tone: 'purple', note: 'Profile complete' },
    ];
  }
  return [
    {
      label: 'Annual Leave',
      value: `${leave.annual} <small style="font-size:13px;color:var(--silver-400)">days left</small>`,
      icon: 'calendar',
      tone: '',
      note: `Of ${leave.annualTotal} days entitlement`,
    },
    {
      label: 'Attendance Today',
      value: '08:32 <small style="font-size:13px;color:var(--silver-400)">AM</small>',
      icon: 'clock',
      tone: 'green',
      note: 'Clocked in · on time',
    },
    {
      label: isManager.value ? 'Team leave' : 'Pending Requests',
      value: isManager.value ? pendingTeam.value : pendingMine.value,
      icon: 'receipt',
      tone: 'amber',
      note: isManager.value
        ? `${pendingTeam.value} direct-report request(s) awaiting review`
        : `${pendingMine.value} leave request awaiting review`,
    },
    {
      label: 'Profile Completeness',
      value: `${completeness}<small style="font-size:14px">%</small>`,
      icon: 'user',
      tone: 'purple',
      note: 'Details up to date',
    },
  ];
});

const quickItems = computed(() => {
  if (isBoss.value) {
    return [
      { icon: 'user', title: 'Staff Profile', desc: 'View your owner profile', action: () => emit('open-profile') },
      { icon: 'calendar', title: 'Leave Requests', desc: 'Review & decide staff leave', action: () => emit('navigate', 'leave') },
      { icon: 'clock', title: 'Staff Attendance', desc: 'View attendance & clock history', action: () => emit('navigate', 'attendance') },
      { icon: 'receipt', title: 'Claim', desc: 'View submitted claims', action: () => emit('navigate', 'claim') },
    ];
  }
  return [
    { icon: 'user', title: 'Staff Profile', desc: 'View your personal & employment info', action: () => emit('open-profile') },
    {
      icon: 'calendar',
      title: isManager.value ? 'Leave & Team' : 'Leave Application',
      desc: isManager.value ? 'Balances, team leave & calendar' : 'Balances, apply leave & calendar',
      action: () => emit('navigate', 'leave'),
    },
    {
      icon: 'clock',
      title: isManager.value ? 'Attendance & Team' : 'Attendance',
      desc: isManager.value ? 'Clock in/out and team attendance' : 'Clock in/out and your daily records',
      action: () => emit('navigate', 'attendance'),
    },
    { icon: 'receipt', title: 'Claim', desc: 'Submit and track your claims', action: () => emit('navigate', 'claim') },
  ];
});
</script>

<template>
  <div class="dashboard-view">
    <div class="welcome-banner">
      <div>
        <h2>{{ greeting }}, {{ firstName }} 👋</h2>
        <p>
          Welcome to your 2en Apps workspace. Here is
          {{ isBoss || isManager ? "your team's" : 'your' }} snapshot for today.
        </p>
      </div>
      <div class="date-chip">{{ todayLabel }}</div>
    </div>

    <div class="user-strip">
      <ProfileAvatar :employee-key="photoKey" :name="fullName" size="lg" :tone="roleKeyClass" />
      <div class="who">
        <h3>
          {{ fullName }}
          <span class="pill" :class="roleTone"><i class="dot"></i>{{ roleLabel }}</span>
        </h3>
        <p>
          {{
            isBoss
              ? 'Owner account — company owner, not an employee'
              : isManager
                ? 'Team manager — attendance, direct reports and leave approvals'
                : 'Your signed-in employee information'
          }}
        </p>
      </div>
      <div class="strip-meta">
        <div v-for="item in stripMeta" :key="item.label">
          <label>{{ item.label }}</label>
          <span>{{ item.value }}</span>
        </div>
      </div>
      <button class="btn btn-primary btn-sm" @click="emit('open-profile')">
        View profile <AppIcon name="arrow" :size="16" />
      </button>
    </div>

    <div class="grid-4" style="margin-bottom:18px">
      <div v-for="stat in stats" :key="stat.label" class="stat">
        <div class="stat-top">
          <div class="stat-label">{{ stat.label }}</div>
          <div class="stat-icon" :class="stat.tone"><AppIcon :name="stat.icon" :size="18" /></div>
        </div>
        <div class="stat-value" v-html="stat.value"></div>
        <div class="stat-note">{{ stat.note }}</div>
      </div>
    </div>

    <div class="grid-2">
      <div class="card">
        <div class="card-head" style="justify-content:center;text-align:center">
          <div>
            <div class="quick-logo"><img :src="logoUrl" alt="2en Apps Sdn. Bhd." /></div>
            <div class="card-title">Quick access</div>
            <div class="card-sub">Everything you need, one click away</div>
          </div>
        </div>
        <div class="quick-grid">
          <button v-for="item in quickItems" :key="item.title" class="quick" @click="item.action">
            <span class="qi"><AppIcon :name="item.icon" :size="18" /></span>
            <span>
              <span class="qt">{{ item.title }}</span>
              <span class="qd">{{ item.desc }}</span>
            </span>
            <AppIcon name="arrow" :size="15" />
          </button>
        </div>
        <div
          v-if="canSeeDirectory"
          style="margin-top:16px;border-top:1px solid var(--silver-100);padding-top:14px"
        >
          <div class="quick" @click="emit('navigate', 'directory')">
            <span class="qi"><AppIcon name="users" :size="18" /></span>
            <span>
              <span class="qt">Staff Directory</span>
              <span class="qd">Open a colleague's staff profile</span>
            </span>
            <AppIcon name="arrow" :size="15" />
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-head">
          <div>
            <div class="card-title">Recent activity</div>
            <div class="card-sub">Your latest interactions</div>
          </div>
        </div>
        <div class="activity-list">
          <div v-for="(item, index) in activity.slice(0, 4)" :key="index" class="activity">
            <span class="ad"></span>
            <div><b>{{ item.a }}</b><p>{{ item.d }}</p></div>
            <time>{{ item.t }}</time>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
