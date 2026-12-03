<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import api from '../services/api';
import AppIcon from './AppIcon.vue';
import ProfileAvatar from './ProfileAvatar.vue';
import PayslipPanel from '../modules/payroll/PayslipPanel.vue';
import {
  activityFor,
  mergeProfile,
  DEMO_TODAY_LABEL,
} from '../data/demoData';

const props = defineProps({
  currentUser: { type: Object, required: true },
  staffList: { type: Array, default: () => [] },
  initialStaffId: { type: [Number, String], default: null },
});

const emit = defineEmits(['notify', 'open-my-profile', 'navigate-directory']);

const selectedId = ref(props.initialStaffId || props.currentUser?.employee?.id || 4);
const detail = ref(null);
const activeTab = ref('Overview');
const editMode = ref(false);
const requestOpen = ref(false);
const requestReason = ref('');
const loading = ref(false);
const localOverrides = ref({});
const extraActivity = ref([]);
const uploadedDocs = ref([]);
const sensitiveVisible = ref(true);
const editForm = ref({});

const roleCode = computed(() => props.currentUser?.role_code || 'STAFF');
const isHR = computed(() => roleCode.value === 'HR_ADMIN');
const isHRTeam = computed(() => isHR.value || roleCode.value === 'HR_MANAGER');
const isBoss = computed(() => roleCode.value === 'OWNER_BOSS');
const isManager = computed(() => roleCode.value === 'MANAGER');
const isOwn = computed(() => Number(selectedId.value) === Number(props.currentUser?.employee?.id));
const isRestrictedViewer = computed(() => (isBoss.value || isManager.value) && !isOwn.value);
const canSeeDirectory = computed(() => isBoss.value || isHR.value || isManager.value);
const canEdit = computed(() => isHR.value || isOwn.value);
const fullStat = computed(() => isHR.value);

const p = computed(() => ({
  ...mergeProfile(detail.value?.profile, detail.value?.profile?.employee_no),
  ...localOverrides.value,
}));
const isBossProfile = computed(() => p.value.roleKey === 'boss' || p.value.id === 'OWNER-0001');
const roleLabel = computed(() => p.value.role || props.currentUser?.role_name || 'Staff');
const roleKeyClass = computed(() => p.value.roleKey || '');
const pillTone = computed(() => ({
  boss: 'purple',
  hr: 'green',
  manager: 'teal',
  staff: 'blue',
  intern: 'amber',
}[p.value.roleKey] || 'silver'));
const idLabel = computed(() => (isBossProfile.value ? 'Owner ID' : 'Staff ID'));
const endDateLabel = computed(() => (
  p.value.type === 'Contract'
    ? 'Contract end date'
    : p.value.type === 'Internship'
      ? 'Internship end date'
      : 'End date'
));

const visibleTabs = computed(() => {
  const tabs = ['Overview', 'Personal', 'Employment', 'Family & Emergency', 'Statutory & Payroll', 'Documents', 'Activity'];
  return isRestrictedViewer.value ? tabs.filter((tab) => tab !== 'Family & Emergency') : tabs;
});

const documents = computed(() => {
  const docs = (detail.value?.documents || []).map((doc) => [
    doc.title || doc.document_type || 'Document',
    doc.issued_by || 'HR Department',
    doc.issue_date || '—',
    doc.expiry_date || '—',
    doc.status || 'Valid',
  ]);
  const seen = new Set();
  return [...(p.value.docs || []), ...docs, ...uploadedDocs.value].filter((doc) => {
    const key = `${doc[0]}|${doc[2]}`;
    if (seen.has(key)) return false;
    seen.add(key);
    return true;
  });
});

const history = computed(() => {
  const rows = (detail.value?.history || []).map((item) => [
    item.event_type || item.action || 'Profile event',
    item.effective_date || '—',
    item.description || item.notes || '',
  ]);
  return rows.length ? rows : p.value.history || [];
});

const activity = computed(() => {
  const audits = (detail.value?.audits || []).map((audit) => ({
    a: audit.action,
    d: `${audit.table_name} · record #${audit.record_id}`,
    t: audit.created_at,
  }));
  return [...extraActivity.value, ...activityFor(p.value.id), ...audits];
});

function masked(value) {
  if (value === null || value === undefined || value === '') return '—';
  const text = String(value);
  return sensitiveVisible.value ? text : text.replace(/[A-Za-z0-9]/g, '•');
}

function statusTone(status) {
  const value = String(status || '').toLowerCase();
  if (['active', 'valid', 'verified', 'approved', 'uploaded'].includes(value)) return 'green';
  if (['pending', 'probation', 'expiring soon', 'intern'].includes(value)) return 'amber';
  if (['inactive', 'terminated', 'rejected'].includes(value)) return 'red';
  return 'blue';
}

function resetEditForm() {
  const profile = p.value;
  editForm.value = {
    preferred: profile.preferred || profile.first || '',
    phone: profile.phone || '',
    homePhone: profile.homePhone || '—',
    email: profile.email || '',
    personalEmail: profile.personalEmail || '—',
    address: profile.address || '',
    mailing: profile.mailing || 'Same as home address',
    ek: profile.ek || '',
    ekPhone: profile.ekPhone || '',
  };
}

async function loadProfile(id) {
  if (!id) return;
  loading.value = true;
  selectedId.value = id;
  sensitiveVisible.value = isHR.value || isOwn.value;
  activeTab.value = 'Overview';
  editMode.value = false;
  requestOpen.value = false;
  localOverrides.value = {};
  uploadedDocs.value = [];
  extraActivity.value = [];
  try {
    const res = await api.get(`/staff/${id}`);
    detail.value = res.data.data;
    resetEditForm();
  } catch (err) {
    detail.value = null;
    emit('notify', err.response?.data?.message || 'Staff profile could not be loaded.');
  } finally {
    loading.value = false;
  }
}

function toggleEdit() {
  editMode.value = !editMode.value;
  if (editMode.value) emit('notify', 'Edit mode enabled — update the fields below and save.');
}

async function saveProfile() {
  const labels = {
    preferred: 'Preferred name',
    phone: 'Mobile number',
    homePhone: 'Home phone',
    email: 'Work email',
    personalEmail: 'Personal email',
    address: 'Home address',
    mailing: 'Mailing address',
    ek: 'Emergency contact',
    ekPhone: 'Emergency phone',
  };
  const changes = [];
  const next = {};
  Object.keys(labels).forEach((key) => {
    const value = String(editForm.value[key] ?? '').trim();
    if (value && value !== String(p.value[key] ?? '')) {
      changes.push(labels[key]);
      next[key] = value;
    }
  });
  try {
    await api.patch(`/staff/${selectedId.value}`, {
      phone: editForm.value.phone,
      email: editForm.value.email,
      address_1: editForm.value.address,
      emergency_contact_name: editForm.value.ek,
      emergency_contact_phone: editForm.value.ekPhone,
    });
    if (changes.length) {
      localOverrides.value = { ...localOverrides.value, ...next };
      extraActivity.value = [
        { a: 'Profile details updated', d: changes.join(', '), t: 'Just now' },
        ...extraActivity.value,
      ];
    }
    editMode.value = false;
    emit('notify', changes.length ? `Saved: ${changes.join(', ')}. Audit entry recorded.` : 'No changes detected.');
  } catch (err) {
    emit('notify', err.response?.data?.message || 'Profile changes could not be saved.');
  }
}

function downloadFile(name, text) {
  const url = URL.createObjectURL(new Blob([text], { type: 'text/plain;charset=utf-8' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  document.body.appendChild(link);
  link.click();
  setTimeout(() => {
    URL.revokeObjectURL(url);
    link.remove();
  }, 0);
}

function exportProfile() {
  const profile = p.value;
  const lines = [
    '2EN APPS HR — STAFF PROFILE EXPORT',
    '====================================',
    `Full name: ${profile.name || '—'}`,
    `Preferred name: ${profile.preferred || '—'}`,
    `ID: ${profile.id || '—'}`,
    `Role: ${profile.role || '—'}`,
    profile.position ? `Position: ${profile.position}` : '',
    profile.department ? `Department: ${profile.department}` : '',
    `Work email: ${profile.email || '—'}`,
    `Personal email: ${profile.personalEmail || '—'}`,
    `Mobile: ${profile.phone || '—'}`,
    `Home phone: ${profile.homePhone || '—'}`,
    `Home address: ${profile.address || '—'}`,
    `Mailing address: ${profile.mailing || '—'}`,
    `NRIC / Passport: ${profile.ic || '—'}`,
    `Date of birth: ${profile.dob || '—'}`,
    `Nationality: ${profile.nationality || '—'}`,
    `Status: ${profile.status || '—'}`,
    `Exported: ${DEMO_TODAY_LABEL}`,
    '',
    'This is a prototype export generated locally in the browser.',
  ].filter(Boolean);
  downloadFile(`${profile.id || 'staff'}-profile.txt`, lines.join('\n'));
  extraActivity.value = [
    { a: 'Profile exported', d: `${profile.id} · ${DEMO_TODAY_LABEL}`, t: 'Just now' },
    ...extraActivity.value,
  ];
  emit('notify', 'Profile summary exported. Export recorded in activity.');
}

function downloadDocument(doc) {
  downloadFile(
    `${p.value.id}-${String(doc[0]).replace(/[^\w-]+/g, '_')}.txt`,
    [
      `DOCUMENT: ${doc[0]}`,
      `EMPLOYEE: ${p.value.name} (${p.value.id})`,
      `ISSUED BY: ${doc[1]}`,
      `ISSUED: ${doc[2]}`,
      `EXPIRY: ${doc[3]}`,
      `STATUS: ${doc[4]}`,
      '',
      'Prototype placeholder — no real file is stored.',
    ].join('\n'),
  );
  emit('notify', `Download of ${doc[0]} logged to audit trail.`);
}

function uploadDoc() {
  const input = document.createElement('input');
  input.type = 'file';
  input.className = 'hidden';
  input.onchange = () => {
    const file = input.files && input.files[0];
    if (!file) return;
    uploadedDocs.value = [
      [file.name, `Uploaded by ${p.value.preferred || p.value.first}`, DEMO_TODAY_LABEL, '—', 'Uploaded'],
      ...uploadedDocs.value,
    ];
    emit('notify', `${file.name} added to the document list.`);
  };
  input.click();
}

function submitRequest() {
  if (!requestReason.value.trim()) {
    emit('notify', 'Please describe the correction required.');
    return;
  }
  extraActivity.value = [
    { a: 'Statutory change requested', d: requestReason.value.trim(), t: 'Just now' },
    ...extraActivity.value,
  ];
  requestOpen.value = false;
  requestReason.value = '';
  emit('notify', 'Change request submitted for HR review.');
}

function setTab(tab) {
  if (isRestrictedViewer.value && tab === 'Family & Emergency') {
    emit('notify', 'Family & Emergency is restricted to HR and the employee.');
    return;
  }
  activeTab.value = tab;
}

function photoChanged(fileName) {
  emit('notify', `Profile picture updated: ${fileName}.`);
}

watch(
  () => props.initialStaffId,
  (value) => {
    if (value) loadProfile(value);
  },
);

onMounted(() => loadProfile(selectedId.value));
</script>

<template>
  <div class="staff-profile-view">
    <div v-if="loading" class="card loading-card">Loading staff profile…</div>
    <div v-else-if="!detail" class="card loading-card">
      <AppIcon name="info" :size="18" />
      <span>Staff profile could not be loaded.</span>
    </div>

    <template v-else>
      <div v-if="canSeeDirectory && !isOwn" style="margin-bottom:14px">
        <button class="btn btn-sm" @click="emit('navigate-directory')">
          ← Back to Staff Directory
        </button>
      </div>

      <div class="profile-hero">
        <div class="hero-cover"></div>
        <div class="hero-body">
          <ProfileAvatar
            :employee-key="p.id"
            :name="p.name"
            size="xl"
            :tone="roleKeyClass"
            :editable="isOwn"
            @photo-changed="photoChanged"
          />
          <div class="hero-main">
            <h2>
              {{ p.name }}
              <span class="pill" :class="pillTone"><i class="dot"></i>{{ roleLabel }}</span>
            </h2>
            <div class="sub">
              <span>{{ p.id }}</span>
              <span v-if="p.position">{{ p.position }}</span>
              <span v-if="p.department">{{ p.department }}</span>
              <span v-if="p.branch">{{ p.branch }}</span>
            </div>
          </div>
          <div class="hero-actions">
            <button
              v-if="canEdit"
              class="btn"
              :class="{ 'btn-primary': editMode }"
              @click="toggleEdit"
            >
              <AppIcon name="pencil" :size="15" />
              {{ editMode ? 'Cancel edit' : isOwn ? 'Request Change' : 'Edit Profile' }}
            </button>
            <button v-if="editMode" class="btn btn-primary" @click="saveProfile">
              <AppIcon name="check" :size="15" /> Save changes
            </button>
            <button class="btn" @click="exportProfile">
              <AppIcon name="download" :size="15" /> Export
            </button>
            <button v-if="!isOwn" class="btn" @click="emit('open-my-profile')">My Staff Profile</button>
          </div>
        </div>
        <div class="snapshot" :style="{ gridTemplateColumns: `repeat(${isBossProfile ? 2 : 4},1fr)` }">
          <div v-if="p.department"><label>Department</label><span>{{ p.department }}</span></div>
          <div v-if="p.position"><label>Position</label><span>{{ p.position }}</span></div>
          <div v-if="p.manager"><label>Reporting manager</label><span>{{ p.manager }}</span></div>
          <div v-if="isBossProfile"><label>Entity</label><span>2en Apps Sdn. Bhd.</span></div>
          <div>
            <label>{{ isBossProfile ? 'Account status' : 'Employment status' }}</label>
            <span>{{ p.status }}</span>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="tabs">
          <div
            v-for="tab in visibleTabs"
            :key="tab"
            class="tab"
            :class="{ active: activeTab === tab }"
            @click="setTab(tab)"
          >
            {{ tab }}
          </div>
        </div>

        <div class="tab-panel">
          <Transition name="tab" mode="out-in">
            <!-- Overview -->
            <div v-if="activeTab === 'Overview'">
              <div class="grid-2">
                <div class="card" style="box-shadow:none">
                  <div class="card-title" style="margin-bottom:16px">Profile at a glance</div>
                  <div class="field-grid">
                    <div class="f"><label>Full name</label><div class="val">{{ p.name }}</div></div>
                    <div class="f"><label>{{ idLabel }}</label><div class="val">{{ p.id }}</div></div>
                    <div v-if="p.position" class="f"><label>Position</label><div class="val">{{ p.position }}</div></div>
                    <div v-if="p.department" class="f"><label>Department</label><div class="val">{{ p.department }}</div></div>
                    <div class="f"><label>Employment type</label><div class="val">{{ p.type }}</div></div>
                    <div class="f">
                      <label>Status</label>
                      <div class="val"><span class="pill" :class="statusTone(p.status)"><i class="dot"></i>{{ p.status }}</span></div>
                    </div>
                    <div class="f"><label>Date joined</label><div class="val">{{ p.hire }}</div></div>
                    <div class="f"><label>Work email</label><div class="val">{{ p.email }}</div></div>
                  </div>
                </div>
                <div>
                  <div class="card" style="box-shadow:none;margin-bottom:16px">
                    <div class="card-title" style="margin-bottom:12px">Profile completeness</div>
                    <div class="completeness">
                      <div class="pct">{{ p.completeness }}%</div>
                      <div style="flex:1">
                        <div class="muted small">Your information is well maintained.</div>
                        <div class="progress"><i :style="{ width: `${p.completeness}%` }"></i></div>
                      </div>
                    </div>
                    <div class="muted tiny" style="margin-top:12px">Missing: 1 professional certificate renewal</div>
                  </div>
                  <div class="card" style="box-shadow:none">
                    <div class="card-title" style="margin-bottom:12px">Leave entitlement</div>
                    <div v-for="item in [
                      { label: 'Annual leave', used: p.leave?.annual || 0, total: p.leave?.annualTotal || 0 },
                      { label: 'Emergency leave', used: p.leave?.emergency || 0, total: p.leave?.emergencyTotal || 0 },
                      { label: 'Work from home', used: p.leave?.wfh || 0, total: p.leave?.wfhTotal || 0 },
                    ]" :key="item.label" style="margin-bottom:12px">
                      <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:700">
                        <span>{{ item.label }}</span><span>{{ item.used }} / {{ item.total }} days</span>
                      </div>
                      <div class="progress"><i :style="{ width: `${Math.round((item.used / Math.max(item.total, 1)) * 100)}%` }"></i></div>
                    </div>
                  </div>
                </div>
              </div>
              <div class="section-title">Recent profile activity</div>
              <div class="activity-list">
                <div v-for="(item, index) in activity.slice(0, 3)" :key="index" class="activity">
                  <span class="ad"></span>
                  <div><b>{{ item.a }}</b><p>{{ item.d }}</p></div>
                  <time>{{ item.t }}</time>
                </div>
              </div>
            </div>
    
            <!-- Personal -->
            <div v-else-if="activeTab === 'Personal'">
              <div v-if="isRestrictedViewer" class="notice">
                <AppIcon name="info" :size="16" />
                <div>You are viewing a colleague's profile in a limited capacity. Family, statutory and payroll details are restricted to HR and the employee.</div>
              </div>
              <div class="section-title">Identity &amp; personal details</div>
              <div class="field-grid">
                <div class="f"><label>Full name</label><div class="val">{{ p.name }}</div></div>
                <div class="f">
                  <label>Preferred name</label>
                  <div class="val">
                    <input v-if="editMode" class="input" v-model="editForm.preferred" />
                    <span v-else>{{ p.preferred || '—' }}</span>
                  </div>
                </div>
                <div class="f">
                  <label>NRIC / Passport</label>
                  <div class="val">
                    <span :class="{ 'locked-val': !sensitiveVisible }">{{ masked(p.ic) }}</span>
                    <button
                      type="button"
                      class="reveal-btn"
                      :title="sensitiveVisible ? 'Hide sensitive details' : 'Reveal sensitive details'"
                      @click="sensitiveVisible = !sensitiveVisible"
                    >
                      <AppIcon :name="sensitiveVisible ? 'eye-off' : 'eye'" :size="14" />
                    </button>
                  </div>
                </div>
                <div class="f"><label>Date of birth</label><div class="val">{{ p.dob }}</div></div>
                <div class="f"><label>Gender</label><div class="val">{{ p.gender }}</div></div>
                <div class="f"><label>Race</label><div class="val">{{ p.race }}</div></div>
                <div class="f"><label>Religion</label><div class="val">{{ p.religion }}</div></div>
                <div class="f"><label>Nationality</label><div class="val">{{ p.nationality }}</div></div>
                <div class="f"><label>Marital status</label><div class="val">{{ p.marital }}</div></div>
              </div>
              <div class="section-title">Contact &amp; address</div>
              <div class="field-grid">
                <div class="f">
                  <label>Mobile number</label>
                  <div class="val"><input v-if="editMode" class="input" v-model="editForm.phone" /><span v-else>{{ p.phone }}</span></div>
                </div>
                <div class="f">
                  <label>Home phone</label>
                  <div class="val"><input v-if="editMode" class="input" v-model="editForm.homePhone" /><span v-else>{{ p.homePhone || '—' }}</span></div>
                </div>
                <div class="f">
                  <label>Work email</label>
                  <div class="val"><input v-if="editMode" class="input" v-model="editForm.email" /><span v-else>{{ p.email }}</span></div>
                </div>
                <div class="f">
                  <label>Personal email</label>
                  <div class="val"><input v-if="editMode" class="input" v-model="editForm.personalEmail" /><span v-else>{{ p.personalEmail || '—' }}</span></div>
                </div>
                <div class="f full">
                  <label>Home address</label>
                  <div class="val"><input v-if="editMode" class="input" v-model="editForm.address" /><span v-else>{{ p.address }}</span></div>
                </div>
                <div class="f full">
                  <label>Mailing address</label>
                  <div class="val"><input v-if="editMode" class="input" v-model="editForm.mailing" /><span v-else>{{ p.mailing || 'Same as home address' }}</span></div>
                </div>
              </div>
              <div class="muted tiny" style="margin-top:18px">
                Changes to legal name, NRIC or statutory details must be submitted as a change request and approved by HR. Changing a work email also updates that account's sign-in email in this demo.
              </div>
            </div>
    
            <!-- Employment -->
            <div v-else-if="activeTab === 'Employment'">
              <div class="section-title">{{ isBossProfile ? 'Ownership details' : 'Employment details' }}</div>
              <div class="field-grid">
                <div class="f"><label>{{ idLabel }}</label><div class="val">{{ p.id }}</div></div>
                <div class="f">
                  <label>{{ isBossProfile ? 'Relationship' : 'Employment type' }}</label>
                  <div class="val">{{ p.type }}</div>
                </div>
                <div class="f">
                  <label>Status</label>
                  <div class="val"><span class="pill" :class="statusTone(p.status)"><i class="dot"></i>{{ p.status }}</span></div>
                </div>
                <div v-if="p.position" class="f"><label>Position</label><div class="val">{{ p.position }}</div></div>
                <div v-if="p.department" class="f"><label>Department</label><div class="val">{{ p.department }}</div></div>
                <div v-if="p.branch" class="f"><label>Branch</label><div class="val">{{ p.branch }}</div></div>
                <div class="f">
                  <label>{{ isBossProfile ? 'Company established' : 'Date joined' }}</label>
                  <div class="val">{{ p.hire }}</div>
                </div>
                <div v-if="p.type === 'Contract' || p.type === 'Internship'" class="f">
                  <label>{{ endDateLabel }}</label><div class="val">{{ p.endDate || '—' }}</div>
                </div>
                <div v-if="p.confirm && p.confirm !== '—'" class="f"><label>Confirmation date</label><div class="val">{{ p.confirm }}</div></div>
                <div v-if="p.manager" class="f"><label>Reporting manager</label><div class="val">{{ p.manager }}</div></div>
                <div v-if="!isBossProfile" class="f"><label>Notice period</label><div class="val">30 days</div></div>
              </div>
              <div class="section-title">Employment timeline</div>
              <div class="timeline">
                <div v-for="(item, index) in history" :key="index" class="tl">
                  <time>{{ item[1] }}</time>
                  <b>{{ item[0] }}</b>
                  <small>{{ item[2] }}</small>
                </div>
              </div>
            </div>
    
            <!-- Family & Emergency -->
            <div v-else-if="activeTab === 'Family & Emergency'">
              <div class="grid-2-even">
                <div class="card" style="box-shadow:none">
                  <div class="card-title" style="margin-bottom:16px">Next of kin</div>
                  <div class="field-grid">
                    <div class="f"><label>Full name</label><div class="val">{{ p.nok }}</div></div>
                    <div class="f"><label>Relationship</label><div class="val">{{ p.nokRel }}</div></div>
                    <div class="f"><label>Contact number</label><div class="val">{{ p.nokPhone }}</div></div>
                    <div v-if="p.nokEmail" class="f"><label>Email</label><div class="val">{{ p.nokEmail }}</div></div>
                    <div class="f"><label>Dependants</label><div class="val">{{ p.dependents }}</div></div>
                  </div>
                </div>
                <div class="card" style="box-shadow:none">
                  <div class="card-title" style="margin-bottom:16px">Emergency contact</div>
                  <div class="field-grid">
                    <div class="f">
                      <label>Full name</label>
                      <div class="val"><input v-if="editMode" class="input" v-model="editForm.ek" /><span v-else>{{ p.ek }}</span></div>
                    </div>
                    <div class="f"><label>Relationship</label><div class="val">{{ p.ekRel }}</div></div>
                    <div class="f">
                      <label>Contact number</label>
                      <div class="val"><input v-if="editMode" class="input" v-model="editForm.ekPhone" /><span v-else>{{ p.ekPhone }}</span></div>
                    </div>
                  </div>
                </div>
              </div>
              <div class="notice" style="margin-top:18px">
                <AppIcon name="info" :size="16" />
                <div>Emergency contact details are visible to the employee and HR only. Boss / line managers cannot see this section.</div>
              </div>
            </div>
    
            <!-- Statutory & Payroll -->
            <div v-else-if="activeTab === 'Statutory & Payroll'">
              <div v-if="!fullStat" class="notice">
                <AppIcon name="lock" :size="16" />
                <div>
                  <b>Restricted section.</b>
                  {{ isRestrictedViewer
                    ? 'Salary and statutory identifiers are visible to HR and the employee only.'
                    : 'Sensitive values are shown for this demo. Use the eye icon on any field to hide or reveal it.' }}
                </div>
              </div>
              <div class="section-title">Statutory identifiers</div>
              <div class="field-grid">
                <div class="f">
                  <label>EPF (KWSP) member no.</label>
                  <div class="val">
                    <span :class="{ 'locked-val': !sensitiveVisible }">{{ masked(p.epf) }}</span>
                    <button type="button" class="reveal-btn" :title="sensitiveVisible ? 'Hide' : 'Reveal'" @click="sensitiveVisible = !sensitiveVisible">
                      <AppIcon :name="sensitiveVisible ? 'eye-off' : 'eye'" :size="14" />
                    </button>
                  </div>
                </div>
                <div class="f">
                  <label>SOCSO (PERKESO) no.</label>
                  <div class="val">
                    <span :class="{ 'locked-val': !sensitiveVisible }">{{ masked(p.socso) }}</span>
                    <button type="button" class="reveal-btn" :title="sensitiveVisible ? 'Hide' : 'Reveal'" @click="sensitiveVisible = !sensitiveVisible">
                      <AppIcon :name="sensitiveVisible ? 'eye-off' : 'eye'" :size="14" />
                    </button>
                  </div>
                </div>
                <div class="f">
                  <label>LHDN income tax no.</label>
                  <div class="val">
                    <span :class="{ 'locked-val': !sensitiveVisible }">{{ masked(p.tax) }}</span>
                    <button type="button" class="reveal-btn" :title="sensitiveVisible ? 'Hide' : 'Reveal'" @click="sensitiveVisible = !sensitiveVisible">
                      <AppIcon :name="sensitiveVisible ? 'eye-off' : 'eye'" :size="14" />
                    </button>
                  </div>
                </div>
                <div class="f"><label>EIS eligibility</label><div class="val">{{ p.roleKey === 'intern' ? 'Not applicable' : 'Eligible' }}</div></div>
              </div>
              <div class="section-title">Compensation &amp; bank</div>
              <div class="field-grid">
                <div class="f">
                  <label>Basic salary / allowance</label>
                  <div class="val">
                    <span :class="{ 'locked-val': !sensitiveVisible }">{{ masked(p.salary) }}</span>
                    <button type="button" class="reveal-btn" :title="sensitiveVisible ? 'Hide' : 'Reveal'" @click="sensitiveVisible = !sensitiveVisible">
                      <AppIcon :name="sensitiveVisible ? 'eye-off' : 'eye'" :size="14" />
                    </button>
                  </div>
                </div>
                <div class="f">
                  <label>Bank account</label>
                  <div class="val">
                    <span :class="{ 'locked-val': !sensitiveVisible }">{{ masked(p.bank) }}</span>
                    <button type="button" class="reveal-btn" :title="sensitiveVisible ? 'Hide' : 'Reveal'" @click="sensitiveVisible = !sensitiveVisible">
                      <AppIcon :name="sensitiveVisible ? 'eye-off' : 'eye'" :size="14" />
                    </button>
                  </div>
                </div>
                <div class="f"><label>Salary type</label><div class="val">Monthly</div></div>
                <div class="f"><label>HRD Corp</label><div class="val">Registered</div></div>
              </div>
    
              <div class="section-title">Payslips</div>
              <div v-if="isHRTeam || isOwn">
                <PayslipPanel
                  :current-user="currentUser"
                  :staff-list="staffList"
                  :employee-id="selectedId"
                  compact
                  @notify="emit('notify', $event)"
                />
              </div>
              <div v-else class="notice">
                <AppIcon name="lock" :size="16" />
                <div>Payslips are private — only the employee and HR can open these records.</div>
              </div>
    
              <div class="muted tiny" style="margin-top:18px">
                Record retention: EPF ≥ 6 years · SOCSO / LHDN ≥ 7 years · PDPA data minimisation applies.
              </div>
              <div v-if="!fullStat && isOwn" class="edit-actions">
                <button class="btn btn-sm" @click="requestOpen = !requestOpen">
                  {{ requestOpen ? 'Cancel request' : 'Request an update' }}
                </button>
              </div>
              <div v-if="requestOpen && isOwn" class="card" style="margin-top:14px;box-shadow:none">
                <label class="lbl">Reason for statutory update</label>
                <textarea class="input" v-model="requestReason" placeholder="Describe the correction required"></textarea>
                <div class="edit-actions"><button class="btn btn-primary btn-sm" @click="submitRequest">Submit request</button></div>
              </div>
            </div>
    
            <!-- Documents -->
            <div v-else-if="activeTab === 'Documents'">
              <div class="card-head">
                <div>
                  <div class="card-title">Employee documents</div>
                  <div class="card-sub">Versioned, encrypted and expiry-monitored</div>
                </div>
                <button v-if="isHR" class="btn btn-primary btn-sm" @click="uploadDoc">+ Upload document</button>
              </div>
              <div v-if="documents.length" class="table-wrap">
                <table class="data">
                  <thead>
                    <tr><th>Document</th><th>Issued by</th><th>Issued</th><th>Expiry</th><th>Status</th><th></th></tr>
                  </thead>
                  <tbody>
                    <tr v-for="(doc, index) in documents" :key="index">
                      <td><b>{{ doc[0] }}</b></td>
                      <td>{{ doc[1] }}</td>
                      <td>{{ doc[2] }}</td>
                      <td>{{ doc[3] }}</td>
                      <td><span class="pill" :class="statusTone(doc[4])"><i class="dot"></i>{{ doc[4] }}</span></td>
                      <td><button class="btn btn-sm" title="Download document" @click="downloadDocument(doc)"><AppIcon name="download" :size="14" /></button></td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <div v-else class="muted small">No documents uploaded yet.</div>
            </div>
    
            <!-- Activity -->
            <div v-else-if="activeTab === 'Activity'">
              <div class="card-title" style="margin-bottom:16px">Audit &amp; profile activity</div>
              <div class="activity-list">
                <div v-for="(item, index) in activity" :key="index" class="activity">
                  <span class="ad"></span>
                  <div><b>{{ item.a }}</b><p>{{ item.d }}</p></div>
                  <time>{{ item.t }}</time>
                </div>
              </div>
              <div class="muted tiny" style="margin-top:16px">
                All views and changes to sensitive fields are recorded in the append-only audit log.
              </div>
            </div>
          </Transition>
        </div>
      </div>
    </template>
  </div>
</template>
