<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api from '../../services/api';
import AppIcon from '../../components/AppIcon.vue';

const props = defineProps({
  currentUser: { type: Object, required: true },
  staffList: { type: Array, default: () => [] },
  employeeId: { type: [Number, String], default: null },
  compact: { type: Boolean, default: false },
});

const emit = defineEmits(['notify']);

const HR_ROLES = ['HR_ADMIN', 'HR_MANAGER'];

const rows = ref([]);
const loading = ref(false);
const loadError = ref('');
const saving = ref(false);
const uploadOpen = ref(false);
const chosenFile = ref(null);
const fileInput = ref(null);
const filters = ref({ employee: '', month: '', year: '', q: '' });
const form = ref({
  employee_id: props.employeeId ? String(props.employeeId) : '',
  pay_month: '',
  notes: '',
});

const roleCode = computed(() => props.currentUser?.role_code || 'STAFF');
const canManage = computed(() => HR_ROLES.includes(roleCode.value));
const isScoped = computed(() => props.employeeId !== null && props.employeeId !== undefined && props.employeeId !== '');

const employeeOptions = computed(() => props.staffList.map((person) => ({
  id: person.id,
  name: person.full_name || '',
  label: `${person.employee_no || '—'} — ${person.full_name || ''}`.trim(),
})));

const visibleRows = computed(() => rows.value.filter((row) => {
  if (isScoped.value && String(row.employee_id) !== String(props.employeeId)) return false;
  if (!isScoped.value && filters.value.employee && String(row.employee_id) !== String(filters.value.employee)) return false;
  if (filters.value.month && row.pay_month !== filters.value.month) return false;
  if (filters.value.year && !String(row.pay_month).startsWith(filters.value.year)) return false;
  if (filters.value.q) {
    const term = filters.value.q.toLowerCase();
    if (!`${row.full_name || ''} ${row.employee_no || ''}`.toLowerCase().includes(term)) return false;
  }
  return true;
}));

const monthOptions = computed(() => {
  const months = new Set();
  rows.value.forEach((row) => {
    if (!isScoped.value || String(row.employee_id) === String(props.employeeId)) months.add(row.pay_month);
  });
  return [...months].sort().reverse();
});

function monthLabel(value) {
  const match = /^(\d{4})-(\d{2})$/.exec(String(value || ''));
  if (!match) return value || '—';
  return new Date(Number(match[1]), Number(match[2]) - 1, 1)
    .toLocaleString('en-MY', { month: 'long', year: 'numeric' });
}

function sizeLabel(bytes) {
  if (!bytes) return '—';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

async function load() {
  loading.value = true;
  loadError.value = '';
  try {
    const res = await api.get('/payslips');
    rows.value = res.data.data || [];
  } catch (err) {
    loadError.value = err.response?.status === 401
      ? 'Sesi tamat. Sila log masuk semula untuk melihat payslip.'
      : err.response?.data?.message || 'Payslip records could not be loaded.';
  } finally {
    loading.value = false;
  }
}

function onFileChange(event) {
  chosenFile.value = event.target.files && event.target.files[0] ? event.target.files[0] : null;
}

async function submitUpload() {
  if (!form.value.employee_id) {
    emit('notify', 'Please select the employee for this payslip.');
    return;
  }
  if (!form.value.pay_month) {
    emit('notify', 'Please choose the pay month.');
    return;
  }
  if (!chosenFile.value) {
    emit('notify', 'Please choose a PDF or image file to upload.');
    return;
  }

  saving.value = true;
  try {
    const data = new FormData();
    data.append('employee_id', form.value.employee_id);
    data.append('pay_month', form.value.pay_month);
    data.append('notes', form.value.notes || '');
    data.append('file', chosenFile.value);

    await api.post('/payslips', data, { headers: { 'Content-Type': 'multipart/form-data' } });

    uploadOpen.value = false;
    chosenFile.value = null;
    form.value.pay_month = '';
    form.value.notes = '';
    if (fileInput.value) fileInput.value.value = '';
    await load();
    emit('notify', 'Payslip uploaded. The upload is recorded in the audit log.');
  } catch (err) {
    emit('notify', err.response?.data?.message || 'Payslip upload failed. Please try again.');
  } finally {
    saving.value = false;
  }
}

async function download(row) {
  try {
    const res = await api.get(`/payslips/${row.id}/download`, { responseType: 'blob' });
    const url = URL.createObjectURL(new Blob([res.data], { type: row.mime_type || 'application/pdf' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = row.file_name || `payslip-${row.pay_month}.pdf`;
    document.body.appendChild(link);
    link.click();
    setTimeout(() => {
      URL.revokeObjectURL(url);
      link.remove();
    }, 0);
    emit('notify', `${row.file_name} downloaded. Access recorded in the audit log.`);
  } catch (err) {
    emit('notify', err.response?.data?.message || 'Payslip could not be downloaded.');
  }
}

async function remove(row) {
  if (!window.confirm(`Delete the ${monthLabel(row.pay_month)} payslip for ${row.full_name}?`)) return;
  try {
    await api.delete(`/payslips/${row.id}`);
    await load();
    emit('notify', 'Payslip record deleted and logged.');
  } catch (err) {
    emit('notify', err.response?.data?.message || 'Payslip could not be deleted.');
  }
}

watch(() => props.employeeId, (value) => {
  form.value.employee_id = value ? String(value) : '';
  load();
});

onMounted(load);
</script>

<template>
  <div class="payslip-panel" :class="{ compact }">
    <div class="card-head">
      <div>
        <div class="card-title">Monthly payslips</div>
        <div class="card-sub">
          {{ canManage
            ? 'Upload, replace and review payslips for every employee and month.'
            : 'Your payslip history, available as soon as HR uploads each month.' }}
        </div>
      </div>
      <button v-if="canManage" class="btn btn-primary btn-sm" @click="uploadOpen = !uploadOpen">
        <AppIcon :name="uploadOpen ? 'back' : 'upload'" :size="14" />
        {{ uploadOpen ? 'Close form' : '+ Upload payslip' }}
      </button>
    </div>

    <div v-if="loadError" class="notice">
      <AppIcon name="info" :size="16" />
      <div>{{ loadError }}</div>
    </div>

    <div v-if="uploadOpen && canManage" class="inner-card ps-upload">
      <div class="grid-2-even">
        <div>
          <label class="lbl">Employee</label>
          <select v-if="!isScoped" v-model="form.employee_id" class="input">
            <option value="">Select employee…</option>
            <option v-for="person in employeeOptions" :key="person.id" :value="person.id">
              {{ person.label }}
            </option>
          </select>
          <div v-else class="input" style="display:flex;align-items:center;background:var(--silver-50)">
            {{ employeeOptions.find((person) => String(person.id) === String(form.employee_id))?.label || 'Selected employee' }}
          </div>
        </div>
        <div>
          <label class="lbl">Pay month</label>
          <input v-model="form.pay_month" class="input" type="month" />
        </div>
      </div>
      <div style="margin-top:14px">
        <label class="lbl">Payslip file (PDF, JPG or PNG · max 10 MB)</label>
        <input ref="fileInput" class="input" type="file" accept=".pdf,.jpg,.jpeg,.png" @change="onFileChange" />
        <div v-if="chosenFile" class="muted tiny" style="margin-top:6px">Selected: {{ chosenFile.name }}</div>
      </div>
      <div style="margin-top:14px">
        <label class="lbl">Note (optional)</label>
        <textarea v-model="form.notes" class="input" rows="2" placeholder="e.g. corrected November payslip"></textarea>
      </div>
      <div class="edit-actions">
        <button class="btn btn-primary btn-sm" :disabled="saving" @click="submitUpload">
          <AppIcon name="check" :size="14" /> {{ saving ? 'Uploading…' : 'Upload payslip' }}
        </button>
        <button class="btn btn-sm" @click="uploadOpen = false">Cancel</button>
      </div>
    </div>

    <div class="ps-filters">
      <template v-if="!isScoped">
        <select v-model="filters.employee" class="input compact">
          <option value="">All employees</option>
          <option v-for="person in employeeOptions" :key="person.id" :value="person.id">{{ person.name || person.label }}</option>
        </select>
      </template>
      <select v-if="monthOptions.length" v-model="filters.month" class="input compact">
        <option value="">All months</option>
        <option v-for="month in monthOptions" :key="month" :value="month">{{ monthLabel(month) }}</option>
      </select>
      <input v-model="filters.year" class="input compact" type="number" min="2000" max="2100" placeholder="Year" style="max-width:110px" />
      <input v-model="filters.q" class="input compact" type="search" placeholder="Search name or ID" />
      <button
        v-if="filters.employee || filters.month || filters.year || filters.q"
        class="btn btn-sm"
        @click="filters = { employee: '', month: '', year: '', q: '' }"
      >
        Clear
      </button>
    </div>

    <div v-if="loading" class="muted small">Loading payslip records…</div>
    <div v-else-if="visibleRows.length" class="table-wrap">
      <table class="data">
        <thead>
          <tr>
            <th>Pay month</th>
            <th v-if="!isScoped">Employee</th>
            <th>File</th>
            <th>Uploaded by</th>
            <th>Size</th>
            <th>Ver.</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in visibleRows" :key="row.id">
            <td><b>{{ monthLabel(row.pay_month) }}</b><div class="muted tiny">{{ row.pay_month }}</div></td>
            <td v-if="!isScoped">
              <b>{{ row.full_name }}</b>
              <div class="muted tiny">{{ row.employee_no }}</div>
            </td>
            <td>
              {{ row.file_name }}
              <div v-if="row.notes" class="muted tiny">{{ row.notes }}</div>
            </td>
            <td>
              {{ row.uploaded_by_name || 'HR' }}
              <div class="muted tiny">{{ row.uploaded_at || '—' }}</div>
            </td>
            <td>{{ sizeLabel(row.size_bytes) }}</td>
            <td><span class="pill silver">{{ row.version }}</span></td>
            <td style="white-space:nowrap">
              <button class="btn btn-sm" title="Download payslip" @click="download(row)">
                <AppIcon name="download" :size="14" />
              </button>
              <button v-if="canManage" class="btn btn-sm" title="Delete payslip" @click="remove(row)">✕</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-else class="muted small">
      No payslips found for this selection.{{ canManage ? ' Use “Upload payslip” to add the first record.' : '' }}
    </div>

    <div class="muted tiny" style="margin-top:14px">
      Payslip files are kept in private storage. Every upload, download and deletion is written to the audit log.
    </div>
  </div>
</template>

<style scoped>
.payslip-panel .card-head { margin-bottom: 14px; }
.ps-upload { margin-bottom: 18px; background: var(--silver-50); }
.ps-filters { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0 14px; }
.ps-filters .input.compact { width: auto; min-width: 155px; }
.payslip-panel.compact .ps-filters { margin: 12px 0 10px; }
</style>
