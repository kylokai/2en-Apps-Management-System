<template>
  <div style="display:flex;flex-direction:column;gap:16px">
    <!-- BAR KAWALAN ATAS: SYNC RAW EXCEL & PILIHAN OVERWRITE -->
    <div class="card" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:14px">
      <div>
        <div style="display:flex;align-items:center;gap:8px">
          <h3 style="margin:0;font-size:18px">Modul 3: Kehadiran &amp; Semakan Log Biometrik (IT &amp; HR)</h3>
          <span v-if="activeImport" class="pill blue">{{ activeImport.period_label }}</span>
        </div>
        <p style="margin:4px 0 0;color:var(--silver-500);font-size:13px">
          Sync terus fail Excel mesin kehadiran. Sistem mengambil <strong>Earliest Clock-In</strong> &amp; <strong>Last Clock-Out</strong> sahaja, mengira <strong>Datang Lewat (&gt;09:00)</strong>, dan menyokong <strong>Mod Semakan Manual HR</strong>.
        </p>
      </div>

      <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px">
        <select
          v-if="imports.length > 0"
          v-model="selectedImportId"
          @change="fetchData(selectedImportId)"
          class="input"
          style="width:auto;min-width:210px"
        >
          <option v-for="imp in imports" :key="imp.id" :value="imp.id">
            {{ imp.file_name }} ({{ imp.period_label }})
          </option>
        </select>

        <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;cursor:pointer;background:var(--silver-100);padding:7px 10px;border-radius:8px">
          <input type="checkbox" v-model="overwriteSameMonth" />
          Ganti data bulan sama
        </label>

        <input
          ref="fileInput"
          type="file"
          accept=".xls,.xlsx,.csv"
          style="display:none"
          @change="handleFileUpload"
        />
        <button class="btn btn-primary" :disabled="uploading" @click="$refs.fileInput.click()">
          {{ uploading ? 'Menyegerak...' : '⬆ Sync Raw Excel (.xls / .xlsx)' }}
        </button>

        <button
          v-if="activeImport"
          class="btn btn-sm"
          style="color:var(--danger);border-color:var(--danger-bg)"
          @click="deleteImport(activeImport.id)"
        >
          Padam
        </button>
      </div>
    </div>

    <!-- MESEJ STATUS -->
    <div
      v-if="statusMessage"
      class="card"
      :style="{
        padding: '12px 16px',
        borderColor: statusError ? 'var(--danger)' : 'var(--success)',
        background: statusError ? 'var(--danger-bg)' : 'var(--success-bg)',
        color: statusError ? 'var(--danger)' : 'var(--success)',
        fontWeight: '700'
      }"
    >
      {{ statusMessage }}
    </div>

    <!-- KEADAAN KOSONG -->
    <div v-if="!loading && !activeImport" class="card" style="text-align:center;padding:48px 20px">
      <div style="font-size:36px;margin-bottom:10px">📊</div>
      <h4 style="margin:0 0 6px">Tiada Rekod Kehadiran Disegerakkan Lagi</h4>
      <p style="margin:0 0 18px;color:var(--silver-500);max-width:480px;margin-inline:auto">
        Klik butang biru <strong>⬆ Sync Raw Excel (.xls / .xlsx)</strong> di penjuru kanan atas untuk memuat naik fail mesin biometrik terus ke portal.
      </p>
      <button class="btn btn-primary" @click="$refs.fileInput.click()">
        ⬆ Sync Raw Excel Sekarang
      </button>
    </div>

    <template v-if="activeImport">
      <!-- BAR PENUKAR TAB & PENAPIS JABATAN (IT & HR) -->
      <div class="card" style="padding:12px 16px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
        <div style="display:flex;flex-wrap:wrap;gap:6px">
          <button
            class="btn btn-sm"
            :class="{ 'btn-primary': activeTab === 'main_logs' }"
            @click="activeTab = 'main_logs'"
          >
            ★ Utama: Attend. Logs (Earliest / Last)
          </button>

          <button
            v-for="sheet in sheets"
            :key="sheet.id"
            class="btn btn-sm"
            :class="{ 'btn-primary': activeTab === 'sheet_' + sheet.sheet_index }"
            @click="activeTab = 'sheet_' + sheet.sheet_index"
          >
            {{ sheet.sheet_index + 1 }}. {{ sheet.sheet_name }}
          </button>
        </div>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
          <div style="display:flex;align-items:center;gap:4px;background:var(--silver-100);padding:3px;border-radius:9px">
            <button
              v-for="deptOpt in ['ALL', 'IT', 'HR']"
              :key="deptOpt"
              class="btn btn-sm"
              style="border:none;padding:4px 10px"
              :class="{ 'btn-primary': selectedDept === deptOpt }"
              @click="selectedDept = deptOpt"
            >
              {{ deptOpt === 'ALL' ? 'Semua (IT & HR)' : deptOpt }}
            </button>
          </div>

          <input
            v-model="searchQuery"
            type="text"
            class="input"
            placeholder="Cari nama staf / ID..."
            style="width:185px;padding:6px 10px"
          />
        </div>
      </div>

      <!-- TAB UTAMA: GRID KALENDAR 1-30 HARI -->
      <div v-if="activeTab === 'main_logs'" style="display:flex;flex-direction:column;gap:14px">
        <div class="card" style="padding:12px 16px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px">
          <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:12px">
            <button class="btn btn-sm btn-primary" @click="openQuickReviseSelector">
              ✎ Buka Mod Semakan Manual HR
            </button>
            <span style="color:var(--silver-500)">atau klik terus mana-mana petak tarikh di bawah.</span>
            <span class="pill" style="background:var(--danger-bg);color:var(--danger)">LATE: Masuk &gt; 09:00</span>
            <span class="pill amber">MISSED: Lupa Clock-Out</span>
            <span class="pill teal">✎ REV: Disunting HR</span>
          </div>
          <div style="font-size:12px;color:var(--silver-500)">
            Jumlah Staf: <strong>{{ filteredAttendLogs.length }}</strong>
          </div>
        </div>

        <div
          v-for="staff in filteredAttendLogs"
          :key="staff.id"
          class="card"
          style="padding:16px;overflow-x:auto"
        >
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px;padding-bottom:10px;border-bottom:1px solid var(--silver-200)">
            <div style="display:flex;align-items:center;gap:10px">
              <span class="pill blue">ID: {{ staff.device_user_id }}</span>
              <strong style="font-size:15px;text-transform:uppercase">{{ staff.staff_name }}</strong>

              <select
                :value="staff.department"
                @change="updateStaffDepartment(staff, $event.target.value)"
                class="input"
                style="width:auto;padding:3px 8px;font-size:12px;font-weight:700"
              >
                <option value="IT">Dept: IT</option>
                <option value="HR">Dept: HR</option>
              </select>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:8px;font-size:12px">
              <span class="pill green">Hadir: {{ staff.summary_data?.calc_present_days ?? 0 }} hari</span>
              <span class="pill blue">Jumlah Jam: {{ staff.summary_data?.calc_total_hours ?? '00:00' }}</span>
              <span class="pill purple">OT Syif: {{ staff.summary_data?.calc_ot_hours ?? '00:00' }}</span>
              <span
                v-if="(staff.summary_data?.calc_late_days ?? 0) > 0"
                class="pill"
                style="background:var(--danger-bg);color:var(--danger)"
              >
                Lewat: {{ staff.summary_data.calc_late_days }}x ({{ staff.summary_data.calc_late_mins }} min)
              </span>
              <span v-if="(staff.summary_data?.calc_missing_out ?? 0) > 0" class="pill amber">
                Lupa Out: {{ staff.summary_data.calc_missing_out }} hari
              </span>
            </div>
          </div>

          <table class="data" style="min-width:1300px;text-align:center;border:1px solid var(--silver-200)">
            <thead>
              <tr>
                <th
                  v-for="d in staff.days_data"
                  :key="'h-' + d.day"
                  style="text-align:center;padding:6px 4px;border-right:1px solid var(--silver-200);min-width:45px"
                >
                  {{ d.day }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td
                  v-for="d in staff.days_data"
                  :key="'c-' + d.day"
                  @click="openReviseModal(staff, d)"
                  style="padding:6px 3px;border-right:1px solid var(--silver-200);vertical-align:top;font-size:11px;line-height:1.35;cursor:pointer"
                  :style="cellBgStyle(d)"
                  :title="cellTooltip(d)"
                >
                  <div v-if="d.is_revised" style="font-size:9px;font-weight:900;color:var(--teal)">✎ REV</div>

                  <template v-if="d.in || d.out">
                    <div style="font-weight:800;font-family:monospace">
                      {{ d.in || '--:--' }}
                    </div>
                    <div style="font-weight:700;font-family:monospace;opacity:0.9">
                      {{ d.out || 'MISSED' }}
                    </div>
                    <div
                      v-if="d.is_late"
                      style="font-size:8px;font-weight:900;color:var(--danger);margin-top:2px"
                    >
                      LATE +{{ d.late_minutes }}m
                    </div>
                    <div
                      v-else-if="(d.punch_count || 0) > 2"
                      style="font-size:8px;opacity:0.75;margin-top:2px"
                    >
                      ({{ d.punch_count }}x log)
                    </div>
                  </template>

                  <template v-else-if="d.shift && d.shift !== 'OFF'">
                    <div style="font-weight:800;font-size:10px;padding:6px 0">{{ d.shift }}</div>
                  </template>

                  <span v-else style="color:var(--silver-400)">+</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- TAB 2..N: PEMBACA KESEMUA HELAIAN EXCEL ASAL -->
      <div v-else class="card" style="overflow-x:auto">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
          <div>
            <h4 style="margin:0">Helaian Excel: {{ currentRawSheet?.sheet_name }}</h4>
            <p style="margin:2px 0 0;font-size:12px;color:var(--silver-500)">
              Data penuh daripada helaian ke-{{ (currentRawSheet?.sheet_index ?? 0) + 1 }} dalam fail {{ activeImport.file_name }}.
            </p>
          </div>
          <span class="pill blue">{{ filteredRawRows.length }} baris</span>
        </div>

        <table class="data" style="border:1px solid var(--silver-200)">
          <tbody>
            <tr
              v-for="(row, rIdx) in filteredRawRows"
              :key="rIdx"
              :style="rIdx < 3 ? 'background:var(--silver-100);font-weight:700' : ''"
            >
              <td
                v-for="(cell, cIdx) in trimmedRow(row)"
                :key="cIdx"
                style="border-right:1px solid var(--silver-200);white-space:pre-line;font-size:12px;padding:7px 9px"
              >
                {{ cell }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- MODAL SEMAKAN MANUAL HR (MANUAL REVISE) -->
    <div
      v-if="reviseModal.open"
      style="position:fixed;inset:0;background:rgba(15,23,42,0.55);display:flex;align-items:center;justify-content:center;z-index:1000;padding:16px"
      @click.self="reviseModal.open = false"
    >
      <div class="card" style="width:100%;max-width:450px;display:flex;flex-direction:column;gap:14px">
        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--silver-200);padding-bottom:10px">
          <div>
            <h4 style="margin:0">Mod Semakan Manual HR (Revise)</h4>
            <div style="font-size:12px;color:var(--silver-500);margin-top:2px">
              Sunting rekod kehadiran bagi staf dan tarikh pilihan
            </div>
          </div>
          <button class="btn btn-sm" @click="reviseModal.open = false">✕</button>
        </div>

        <div style="display:grid;grid-template-columns:2fr 1fr;gap:10px">
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px">Nama Staf</label>
            <select v-model="reviseModal.logId" @change="onModalStaffOrDayChange" class="input">
              <option v-for="s in attendLogs" :key="s.id" :value="s.id">
                {{ s.staff_name }} ({{ s.department }})
              </option>
            </select>
          </div>
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px">Hari ke-</label>
            <select v-model="reviseModal.day" @change="onModalStaffOrDayChange" class="input">
              <option v-for="n in 31" :key="n" :value="n">Hari {{ n }}</option>
            </select>
          </div>
        </div>

        <div
          v-if="reviseModal.rawTimes.length > 0"
          style="background:var(--silver-100);padding:8px 12px;border-radius:8px;font-size:12px"
        >
          <strong>Log Asal Mesin ({{ reviseModal.rawTimes.length }} imbasan):</strong>
          <div style="font-family:monospace;margin-top:4px">
            {{ reviseModal.rawTimes.join('  |  ') }}
          </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px">
              Earliest Clock-In
            </label>
            <input v-model="reviseModal.clockIn" type="time" class="input" />
          </div>
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px">
              Last Clock-Out
            </label>
            <input v-model="reviseModal.clockOut" type="time" class="input" />
          </div>
        </div>

        <div>
          <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px">
            Status Kehadiran / Pengecualian
          </label>
          <select v-model="reviseModal.status" class="input">
            <option value="">Auto (Ikut Masa Clock-In &amp; Out)</option>
            <option value="N (Normal)">Hadir Normal (09:00 - 18:00)</option>
            <option value="A (12H)">Syif Siang 12J (09:00 - 21:00)</option>
            <option value="B (12H)">Syif Malam 12J (21:00 - 09:00)</option>
            <option value="WFH">Work From Home (WFH)</option>
            <option value="LEAVE">Cuti Tahunan / Ganti (LEAVE)</option>
            <option value="MC">Cuti Sakit (MC)</option>
            <option value="OFF">Off Day / Tidak Hadir (OFF)</option>
          </select>
        </div>

        <div>
          <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px">
            Catatan Semakan HR
          </label>
          <input
            v-model="reviseModal.remark"
            type="text"
            class="input"
            placeholder="Cth: Lupa thumbprint balik / Keluar urusan rasmi"
          />
        </div>

        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px">
          <button class="btn" @click="reviseModal.open = false">Batal</button>
          <button class="btn btn-primary" :disabled="savingRevise" @click="saveRevision">
            {{ savingRevise ? 'Menyimpan...' : 'Simpan Semakan Manual' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import api from '../../services/api';

const loading = ref(true);
const uploading = ref(false);
const savingRevise = ref(false);
const overwriteSameMonth = ref(true);
const imports = ref([]);
const selectedImportId = ref(null);
const activeImport = ref(null);
const attendLogs = ref([]);
const sheets = ref([]);
const activeTab = ref('main_logs');
const selectedDept = ref('ALL');
const searchQuery = ref('');
const statusMessage = ref('');
const statusError = ref(false);

const reviseModal = ref({
  open: false,
  logId: null,
  staffName: '',
  department: 'IT',
  day: 1,
  clockIn: '',
  clockOut: '',
  status: '',
  remark: '',
  rawTimes: [],
});

const fetchData = async (importId = null) => {
  loading.value = true;
  try {
    const params = importId ? { import_id: importId } : {};
    const res = await api.get('/attendances', { params });
    imports.value = res.data.imports || [];
    activeImport.value = res.data.active_import || null;
    selectedImportId.value = activeImport.value ? activeImport.value.id : null;
    attendLogs.value = res.data.attend_logs || [];
    sheets.value = res.data.sheets || [];
  } catch (err) {
    statusError.value = true;
    statusMessage.value = 'Gagal memuatkan data kehadiran dari pelayan.';
  } finally {
    loading.value = false;
  }
};

const handleFileUpload = async (event) => {
  const file = event.target.files[0];
  if (!file) return;

  uploading.value = true;
  statusMessage.value = '';
  statusError.value = false;

  const formData = new FormData();
  formData.append('file', file);
  formData.append('overwrite', overwriteSameMonth.value ? '1' : '0');

  try {
    const res = await api.post('/attendances/import', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    statusMessage.value = res.data.message || 'Fail berjaya disegerakkan!';
    activeTab.value = 'main_logs';
    await fetchData(res.data.import_id);
  } catch (err) {
    statusError.value = true;
    statusMessage.value = err.response?.data?.message || 'Ralat semasa memuat naik fail Excel.';
  } finally {
    uploading.value = false;
    event.target.value = '';
  }
};

const updateStaffDepartment = async (staff, newDept) => {
  try {
    const res = await api.post(`/attendances/logs/${staff.id}/revise`, {
      department: newDept,
    });
    staff.department = res.data.department;
    statusError.value = false;
    statusMessage.value = `Jabatan untuk ${staff.staff_name} dikemas kini kepada ${newDept}.`;
  } catch (err) {
    statusError.value = true;
    statusMessage.value = 'Gagal mengemas kini jabatan staf.';
  }
};

const openReviseModal = (staff, dayObj) => {
  reviseModal.value = {
    open: true,
    logId: staff.id,
    staffName: staff.staff_name,
    department: staff.department || 'IT',
    day: dayObj.day,
    clockIn: dayObj.in || '',
    clockOut: dayObj.out || '',
    status: ['LEAVE', 'MC', 'WFH', 'OFF'].includes(dayObj.shift) ? dayObj.shift : '',
    remark: dayObj.remark || '',
    rawTimes: dayObj.times || [],
  };
};

const openQuickReviseSelector = () => {
  if (filteredAttendLogs.value.length === 0) return;
  const firstStaff = filteredAttendLogs.value[0];
  const firstDay = firstStaff.days_data[0] || { day: 1 };
  openReviseModal(firstStaff, firstDay);
};

const onModalStaffOrDayChange = () => {
  const staff = attendLogs.value.find((s) => s.id === reviseModal.value.logId);
  if (!staff) return;
  const dayObj = (staff.days_data || []).find((d) => d.day === reviseModal.value.day);
  if (dayObj) {
    openReviseModal(staff, dayObj);
  }
};

const saveRevision = async () => {
  savingRevise.value = true;
  const staff = attendLogs.value.find((s) => s.id === reviseModal.value.logId);
  try {
    const res = await api.post(`/attendances/logs/${reviseModal.value.logId}/revise`, {
      department: staff ? staff.department : 'IT',
      day: reviseModal.value.day,
      clock_in: reviseModal.value.clockIn,
      clock_out: reviseModal.value.clockOut,
      status: reviseModal.value.status,
      remark: reviseModal.value.remark,
    });

    if (staff) {
      staff.days_data = res.data.days_data;
      staff.summary_data = res.data.summary_data;
    }

    statusError.value = false;
    statusMessage.value = `Semakan manual hari ke-${reviseModal.value.day} (${staff?.staff_name || ''}) telah disimpan.`;
    reviseModal.value.open = false;
  } catch (err) {
    statusError.value = true;
    statusMessage.value = err.response?.data?.message || 'Gagal menyimpan semakan manual.';
  } finally {
    savingRevise.value = false;
  }
};

const deleteImport = async (id) => {
  if (!confirm('Padam rekod fail Excel ini dari pangkalan data?')) return;
  try {
    await api.delete(`/attendances/${id}`);
    statusError.value = false;
    statusMessage.value = 'Rekod import telah dipadam.';
    await fetchData();
  } catch (err) {
    statusError.value = true;
    statusMessage.value = 'Gagal memadam rekod.';
  }
};

const filteredAttendLogs = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  return attendLogs.value.filter((s) => {
    const matchDept = selectedDept.value === 'ALL' || (s.department || 'IT') === selectedDept.value;
    const matchQuery =
      !q ||
      s.staff_name.toLowerCase().includes(q) ||
      String(s.device_user_id).toLowerCase().includes(q);
    return matchDept && matchQuery;
  });
});

const currentRawSheet = computed(() => {
  if (!activeTab.value.startsWith('sheet_')) return null;
  const idx = parseInt(activeTab.value.replace('sheet_', ''), 10);
  return sheets.value.find((s) => s.sheet_index === idx) || null;
});

const filteredRawRows = computed(() => {
  if (!currentRawSheet.value) return [];
  const rows = currentRawSheet.value.rows_data || [];
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return rows;
  return rows.filter((r, idx) => idx < 4 || r.some((cell) => String(cell).toLowerCase().includes(q)));
});

const trimmedRow = (row) => {
  let lastNonEmpty = row.length - 1;
  while (lastNonEmpty > 0 && (row[lastNonEmpty] === '' || row[lastNonEmpty] === null)) {
    lastNonEmpty--;
  }
  return row.slice(0, lastNonEmpty + 1);
};

const cellBgStyle = (dayObj) => {
  if (dayObj.shift === 'MISSING OUT') return 'background:var(--warning-bg);color:var(--warning)';
  if (['LEAVE', 'MC', 'WFH'].includes(dayObj.shift)) return 'background:var(--teal-bg);color:var(--teal)';
  if (dayObj.is_late) return 'background:var(--danger-bg);color:var(--danger)';
  if (!dayObj.in && !dayObj.out) return '';
  if (dayObj.shift.startsWith('A')) return 'background:var(--royal-50);color:var(--royal-700)';
  if (dayObj.shift.startsWith('B')) return 'background:var(--purple-bg);color:var(--purple)';
  return 'background:var(--success-bg);color:var(--success)';
};

const cellTooltip = (dayObj) => {
  const parts = [`Hari ${dayObj.day} (Klik untuk sunting)`];
  if (dayObj.times && dayObj.times.length > 0) {
    parts.push(`Semua log mesin: ${dayObj.times.join(', ')}`);
  }
  if (dayObj.is_late) {
    parts.push(`Lewat ${dayObj.late_minutes} minit`);
  }
  if (dayObj.remark) {
    parts.push(`Catatan HR: ${dayObj.remark}`);
  }
  return parts.join(' | ');
};

onMounted(() => {
  fetchData();
});
</script>