<template>
  <div style="display:flex;flex-direction:column;gap:8px">
    <!-- BAR KAWALAN UTAMA GABUNGAN (LEBIH PADAT) -->
    <div class="card" style="padding:10px 14px;display:flex;flex-direction:column;gap:8px">
      <!-- Baris 1: Tajuk Ringkas + Kawalan Fail Excel -->
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px">
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:7px">
          <h3 style="margin:0;font-size:15px;color:#0f172a">Kehadiran &amp; Log Biometrik (IT &amp; HR)</h3>
          <span v-if="activeImport" class="pill blue" style="font-size:10.5px;padding:2px 8px">{{ activeImport.period_label }}</span>
          <span style="font-size:11px;color:#64748b">
            • {{ filteredAttendLogs.length }} rekod pekerja
            <template v-if="viewMode === 'master_table'">
              (Klik nama untuk buka Jadual Grid 1–31 Hari)
            </template>
            <template v-else>
              (Klik mana-mana petak tarikh untuk sunting)
            </template>
          </span>
        </div>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px">
          <select
            v-if="imports.length > 0"
            v-model="selectedImportId"
            @change="fetchData(selectedImportId)"
            class="input"
            style="width:auto;min-width:175px;padding:4px 8px;font-size:12px"
          >
            <option v-for="imp in imports" :key="imp.id" :value="imp.id">
              {{ imp.file_name }} ({{ imp.period_label }})
            </option>
          </select>

          <label style="display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:600;cursor:pointer;background:#f1f5f9;color:#334155;padding:4px 8px;border-radius:6px">
            <input type="checkbox" v-model="overwriteSameMonth" />
            Ganti bulan sama
          </label>

          <input
            ref="fileInput"
            type="file"
            accept=".xls,.xlsx,.csv"
            style="display:none"
            @change="handleFileUpload"
          />
          <button class="btn btn-sm btn-primary" style="padding:4px 10px;font-size:11.5px" :disabled="uploading" @click="$refs.fileInput.click()">
            {{ uploading ? 'Menyegerak...' : '⬆ Sync Excel' }}
          </button>

          <button
            v-if="activeImport"
            class="btn btn-sm"
            style="color:#b91c1c;border-color:#fecaca;background:#fef2f2;padding:4px 8px;font-size:11.5px"
            @click="deleteImport(activeImport.id)"
          >
            Padam
          </button>
        </div>
      </div>

      <!-- Baris 2: Penukar Mod Jadual + Petunjuk + Penapis -->
      <div
        v-if="activeImport"
        style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px;padding-top:7px;border-top:1px solid #e2e8f0"
      >
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:5px;font-size:11px">
          <div style="display:flex;align-items:center;gap:2px;background:#f1f5f9;padding:2px;border-radius:6px">
            <button
              class="btn btn-sm"
              style="border:none;padding:3px 9px;font-size:11px"
              :class="{ 'btn-primary': viewMode === 'master_table' }"
              @click="viewMode = 'master_table'"
            >
              📊 Ringkasan Semua Staf
            </button>
            <button
              class="btn btn-sm"
              style="border:none;padding:3px 9px;font-size:11px"
              :class="{ 'btn-primary': viewMode === 'excel_matrix' }"
              @click="viewMode = 'excel_matrix'"
            >
              📋 Jadual Grid Excel (1–31 Hari)
            </button>
          </div>

          <button class="btn btn-sm btn-primary" style="padding:3px 9px;font-size:11px" @click="openQuickReviseSelector">
            ✎ Kemas Kini Log HR
          </button>

          <template v-if="viewMode === 'excel_matrix'">
            <span class="badge-soft badge-purple">OT 24J</span>
            <span class="badge-soft badge-danger">LATE / MIA</span>
            <span class="badge-soft badge-amber">MISSED</span>
            <span class="badge-soft badge-teal">Site / WFA / Cuti</span>
          </template>
        </div>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:5px">
          <div style="display:flex;align-items:center;gap:2px;background:#f1f5f9;padding:2px;border-radius:6px">
            <button
              v-for="deptOpt in ['ALL', 'IT', 'HR']"
              :key="deptOpt"
              class="btn btn-sm"
              style="border:none;padding:2px 7px;font-size:11px"
              :class="{ 'btn-primary': selectedDept === deptOpt }"
              @click="selectedDept = deptOpt"
            >
              {{ deptOpt === 'ALL' ? 'Semua' : deptOpt }}
            </button>
          </div>

          <input
            v-model="searchQuery"
            type="text"
            class="input"
            placeholder="Cari nama / ID..."
            style="width:150px;padding:3px 8px;font-size:11.5px"
          />
        </div>
      </div>
    </div>

    <!-- MESEJ STATUS -->
    <div
      v-if="statusMessage"
      class="card"
      :style="{
        padding: '6px 12px',
        borderColor: statusError ? '#fca5a5' : '#86efac',
        background: statusError ? '#fef2f2' : '#f0fdf4',
        color: statusError ? '#991b1b' : '#166534',
        fontWeight: '600',
        fontSize: '12px'
      }"
    >
      {{ statusMessage }}
    </div>

    <!-- KEADAAN KOSONG -->
    <div v-if="!loading && !activeImport" class="card" style="text-align:center;padding:38px 20px">
      <div style="font-size:32px;margin-bottom:6px">📊</div>
      <h4 style="margin:0 0 6px;color:#0f172a">Tiada Rekod Kehadiran Disegerakkan Lagi</h4>
      <p style="margin:0 0 14px;color:#64748b;max-width:440px;margin-inline:auto;font-size:12.5px">
        Klik butang biru <strong>⬆ Sync Excel</strong> di penjuru kanan atas untuk memuat naik fail mesin biometrik terus ke portal.
      </p>
      <button class="btn btn-primary" @click="$refs.fileInput.click()">
        ⬆ Sync Raw Excel Sekarang
      </button>
    </div>

    <template v-if="activeImport">
      <!-- PAPARAN 1: RINGKASAN BULANAN SEMUA PEKERJA (SENARAI BACAAN SAHAJA) -->
      <div v-if="viewMode === 'master_table'" class="card" style="padding:10px 12px">
        <div class="master-table-wrap">
          <table class="master-table">
            <thead>
              <tr>
                <th style="width:44px;text-align:center">ID</th>
                <th style="text-align:left">Nama Pekerja / Intern</th>
                <th style="width:76px;text-align:center">Jabatan</th>
                <th style="width:112px;text-align:center">Kategori Syif</th>
                <th style="width:68px;text-align:center">Hadir</th>
                <th style="width:78px;text-align:center">Jumlah Jam</th>
                <th style="width:94px;text-align:center">OT Bulanan</th>
                <th style="width:98px;text-align:center">Lewat</th>
                <th style="width:68px;text-align:center">Lupa Out</th>
                <th style="width:120px;text-align:center">Site / WFA</th>
                <th style="width:72px;text-align:center">Cuti / Off</th>
                <th style="width:52px;text-align:center">MIA</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(staff, sIdx) in filteredAttendLogs"
                :key="staff.id"
                :style="{ backgroundColor: getPersonTheme(sIdx).bg }"
              >
                <td
                  class="cell-id"
                  :style="{ borderLeft: '4px solid ' + getPersonTheme(sIdx).border }"
                >
                  {{ staff.device_user_id }}
                </td>

                <td
                  class="cell-name"
                  style="cursor:pointer"
                  title="Klik untuk buka Jadual Grid Excel (1–31 Hari) staf ini"
                  @click="focusStaffMatrix(staff)"
                >
                  {{ staff.staff_name }}
                </td>

                <td style="text-align:center">
                  <select
                    :value="staff.department"
                    @change="updateStaffDepartment(staff, $event.target.value)"
                    class="dept-select"
                  >
                    <option value="IT">IT</option>
                    <option value="HR">HR</option>
                  </select>
                </td>

                <td style="text-align:center">
                  <span
                    v-if="staff.summary_data?.ot_eligible"
                    class="badge-soft badge-purple"
                  >
                    Syif 24J • OT
                  </span>
                  <span v-else class="badge-soft badge-neutral">
                    Pejabat 9–6
                  </span>
                </td>

                <td class="cell-num" style="font-weight:700;color:#15803d">
                  {{ staff.summary_data?.calc_present_days ?? 0 }} hari
                </td>

                <td class="cell-num" style="font-weight:700;color:#0f172a">
                  {{ staff.summary_data?.calc_total_hours ?? '00:00' }}
                </td>

                <td class="cell-num">
                  <span
                    v-if="staff.summary_data?.ot_eligible && (staff.summary_data?.calc_ot_days ?? 0) > 0"
                    style="font-weight:700;color:#6d28d9"
                  >
                    {{ staff.summary_data?.calc_ot_hours ?? '0j 00m' }}
                  </span>
                  <span v-else-if="staff.summary_data?.ot_eligible" class="num-zero">0j 00m</span>
                  <span v-else class="num-zero">—</span>
                </td>

                <td class="cell-num">
                  <span
                    v-if="(staff.summary_data?.calc_late_days ?? 0) > 0"
                    style="font-weight:700;color:#b91c1c"
                  >
                    {{ staff.summary_data.calc_late_days }}x ({{ staff.summary_data.calc_late_mins }}m)
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td class="cell-num">
                  <span
                    v-if="(staff.summary_data?.calc_missing_out ?? 0) > 0"
                    style="font-weight:700;color:#b45309"
                  >
                    {{ staff.summary_data.calc_missing_out }}h
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td
                  class="cell-num"
                  :title="countSpecialDays(staff).siteSummary || ''"
                >
                  <span
                    v-if="countSpecialDays(staff).siteOrWfa > 0"
                    class="badge-soft badge-teal"
                  >
                    {{ countSpecialDays(staff).siteOrWfa }}h ({{ countSpecialDays(staff).siteShortList }})
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td class="cell-num">
                  <span
                    v-if="countSpecialDays(staff).leaveOrOff > 0"
                    style="font-weight:600;color:#334155"
                  >
                    {{ countSpecialDays(staff).leaveOrOff }}h
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td class="cell-num">
                  <span
                    v-if="countSpecialDays(staff).mia > 0"
                    style="font-weight:700;color:#b91c1c"
                  >
                    {{ countSpecialDays(staff).mia }}h
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>
              </tr>

              <tr v-if="filteredAttendLogs.length === 0">
                <td colspan="12" style="text-align:center;padding:20px;color:#64748b">
                  Tiada rekod pekerja ditemui untuk carian ini.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- PAPARAN 2: JADUAL GRID EXCEL PADAT (BERHENTI TEPAT PADA KOLUM 31, TANPA SKROL MENEGAK DALAMAN) -->
      <div v-else class="card" style="padding:8px 10px">
        <div class="excel-matrix-wrap">
          <table class="excel-matrix">
            <thead>
              <tr>
                <th class="sticky-col-id sticky-top-header">ID</th>
                <th class="sticky-col-name sticky-top-header">Nama Pekerja</th>
                <th class="sticky-top-header" style="min-width:46px;max-width:46px">Dept</th>
                <th
                  v-for="dayNum in 31"
                  :key="'mh-' + dayNum"
                  class="sticky-top-header day-header"
                >
                  {{ dayNum }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(staff, sIdx) in filteredAttendLogs"
                :key="'row-' + staff.id"
              >
                <!-- Kolum Kiri Melekat: ID -->
                <td
                  class="sticky-col-id"
                  :style="{
                    backgroundColor: getPersonTheme(sIdx).bg,
                    borderLeft: '3px solid ' + getPersonTheme(sIdx).border
                  }"
                >
                  {{ staff.device_user_id }}
                </td>

                <!-- Kolum Kiri Melekat: Nama & Jenis Syif -->
                <td
                  class="sticky-col-name"
                  :style="{ backgroundColor: getPersonTheme(sIdx).bg }"
                >
                  <div style="font-weight:800;color:#0f172a;text-transform:uppercase;font-size:10.5px;line-height:1.15">
                    {{ staff.staff_name }}
                  </div>
                  <div style="margin-top:1px">
                    <span
                      v-if="staff.summary_data?.ot_eligible"
                      style="font-size:8px;font-weight:700;color:#6d28d9"
                    >
                      Syif 24J
                    </span>
                    <span v-else style="font-size:8px;color:#64748b">
                      9–6
                    </span>
                  </div>
                </td>

                <!-- Jabatan -->
                <td
                  style="text-align:center;padding:2px"
                  :style="{ backgroundColor: getPersonTheme(sIdx).bg }"
                >
                  <select
                    :value="staff.department"
                    @change="updateStaffDepartment(staff, $event.target.value)"
                    class="dept-select-mini"
                  >
                    <option value="IT">IT</option>
                    <option value="HR">HR</option>
                  </select>
                </td>

                <!-- Sel 1 hingga 31 Hari (Padat) -->
                <td
                  v-for="d in staff.days_data"
                  :key="'mc-' + staff.id + '-' + d.day"
                  class="matrix-day-cell"
                  :style="cellBgStyle(d)"
                  :title="cellTooltip(d)"
                  @click="openReviseModal(staff, d)"
                >
                  <div v-if="d.is_revised" style="font-size:7px;font-weight:800;color:#0f766e;line-height:1">✎REV</div>

                  <template v-if="d.in || d.out">
                    <div
                      v-if="shortShiftBadge(d.shift)"
                      style="font-size:7px;font-weight:800;opacity:0.85;line-height:1.05"
                    >
                      {{ shortShiftBadge(d.shift) }}
                    </div>
                    <div style="font-weight:700;font-family:monospace;font-size:9.5px;line-height:1.1">
                      {{ d.in || '--:--' }}
                    </div>
                    <div style="font-weight:600;font-family:monospace;font-size:9.5px;opacity:0.9;line-height:1.1">
                      {{ d.out || 'MISS' }}
                    </div>
                    <div
                      v-if="(d.ot_minutes || 0) > 0"
                      style="font-size:7px;font-weight:800;color:#6d28d9;line-height:1.05"
                    >
                      +{{ d.ot_label }}
                    </div>
                    <div
                      v-else-if="d.is_late"
                      style="font-size:7px;font-weight:800;color:#b91c1c;line-height:1.05"
                    >
                      +{{ d.late_minutes }}m
                    </div>
                  </template>

                  <template v-else-if="d.shift && !['OFF', 'C'].includes(d.shift)">
                    <div style="font-weight:700;font-size:8.5px;padding:1px 0;line-height:1.1">
                      {{ shortEmptyShiftLabel(d.shift) }}
                    </div>
                  </template>

                  <span v-else style="color:#94a3b8;font-size:9px">{{ d.shift === 'C' ? 'C' : '+' }}</span>

                  <!-- PAPAR PERNYATAAN CATATAN HR TERUS DALAM PETAK -->
                  <div
                    v-if="d.remark"
                    style="font-size:7.5px;font-weight:700;color:#1e293b;background:rgba(255,255,255,0.88);border:1px solid rgba(148,163,184,0.45);border-radius:3px;padding:0 2px;margin-top:2px;white-space:normal;word-break:break-word;line-height:1.05"
                  >
                    {{ d.remark }}
                  </div>
                </td>
              </tr>

              <tr v-if="filteredAttendLogs.length === 0">
                <td colspan="34" style="text-align:center;padding:20px;color:#64748b">
                  Tiada rekod pekerja ditemui untuk carian ini.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <!-- MODAL SEMAKAN MANUAL HR -->
    <div
      v-if="reviseModal.open"
      style="position:fixed;inset:0;background:rgba(15,23,42,0.5);display:flex;align-items:center;justify-content:center;z-index:1000;padding:16px"
      @click.self="reviseModal.open = false"
    >
      <div class="card" style="width:100%;max-width:470px;display:flex;flex-direction:column;gap:14px">
        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e2e8f0;padding-bottom:10px">
          <div>
            <h4 style="margin:0;color:#0f172a">Kemas Kini Log &amp; Lokasi Tugas (HR)</h4>
            <div style="font-size:12px;color:#64748b;margin-top:2px">
              Tetapkan lokasi site/pejabat, syif roster, atau betulkan masa hadir
            </div>
          </div>
          <button class="btn btn-sm" @click="reviseModal.open = false">✕</button>
        </div>

        <div style="display:grid;grid-template-columns:2fr 1fr;gap:10px">
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">Nama Staf / Intern</label>
            <select v-model="reviseModal.logId" @change="onModalStaffOrDayChange" class="input">
              <option v-for="s in attendLogs" :key="s.id" :value="s.id">
                {{ s.staff_name }} ({{ s.department }})
              </option>
            </select>
          </div>
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">Hari ke-</label>
            <select v-model="reviseModal.day" @change="onModalStaffOrDayChange" class="input">
              <option v-for="n in 31" :key="n" :value="n">Hari {{ n }}</option>
            </select>
          </div>
        </div>

        <div
          v-if="reviseModal.rawTimes.length > 0"
          style="background:#f8fafc;border:1px solid #e2e8f0;padding:8px 12px;border-radius:8px;font-size:12px"
        >
          <strong style="color:#334155">Log Asal Mesin ({{ reviseModal.rawTimes.length }} imbasan):</strong>
          <div style="font-family:monospace;margin-top:4px;color:#0f172a">
            {{ reviseModal.rawTimes.join('  |  ') }}
          </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">
              Earliest Clock-In
            </label>
            <input v-model="reviseModal.clockIn" type="time" class="input" />
          </div>
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">
              Last Clock-Out
            </label>
            <input v-model="reviseModal.clockOut" type="time" class="input" />
          </div>
        </div>

        <div>
          <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">
            Lokasi Tugas / Kod Syif / Status Kehadiran
          </label>
          <select v-model="reviseModal.status" class="input">
            <option value="">Auto (Kesan dari Masa Clock-In &amp; Out)</option>
            <optgroup label="Lokasi Tugas &amp; Kerja Luar">
              <option value="WFA">WFA — Work From Anywhere</option>
              <option value="WFH">WFH — Work From Home</option>
              <option value="ClientSite">ClientSite — Tapak Pelanggan (Client Site)</option>
              <option value="HQ Office">HQ Office — Ibu Pejabat (HQ)</option>
              <option value="BPH Site">BPH Site — Tapak BPH</option>
              <option value="SPRM Site">SPRM Site — Tapak SPRM</option>
              <option value="JPS Office">JPS Office — Pejabat JPS</option>
            </optgroup>
            <optgroup label="Syif Tugas &amp; OT Roster JPS">
              <option value="OT">OT — Kerja Lebih Masa / Ganti Off Day (100% Kira OT)</option>
              <option value="A (0900-2100)">A — Syif Siang 12J (09:00 - 21:00)</option>
              <option value="B (2100-0900)">B — Syif Malam 12J (21:00 - 09:00)</option>
              <option value="BA">BA — Backup Shift A (12J)</option>
              <option value="BB">BB — Backup Shift B (12J)</option>
              <option value="N (0900-1800)">N — Waktu Normal (09:00 - 18:00)</option>
            </optgroup>
            <optgroup label="Cuti, Hari Rehat &amp; Ketidakhadiran">
              <option value="C">C — Off Day (Hari Rehat)</option>
              <option value="AL">AL — Annual Leave (Cuti Tahunan)</option>
              <option value="EL">EL — Emergency Leave (Cuti Kecemasan)</option>
              <option value="MC">MC — Medical Certificate (Cuti Sakit)</option>
              <option value="MIA">MIA — Missing In Action (Tiada Rekod / Tidak Hadir Tanpa Notis)</option>
            </optgroup>
          </select>
        </div>

        <div>
          <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">
            Catatan Semakan HR
          </label>
          <input
            v-model="reviseModal.remark"
            type="text"
            class="input"
            placeholder="Cth: Ada bengkel / Bertugas di BPH Site / WFA"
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
const viewMode = ref('master_table');
const selectedDept = ref('ALL');
const searchQuery = ref('');
const statusMessage = ref('');
const statusError = ref(false);

const PERSON_THEMES = [
  { bg: '#f4f8ff', border: '#3b82f6' },
  { bg: '#f3fbf7', border: '#10b981' },
  { bg: '#f8f5ff', border: '#8b5cf6' },
  { bg: '#fffaf0', border: '#f59e0b' },
  { bg: '#f2fbfb', border: '#14b8a6' },
  { bg: '#fdf5f8', border: '#ec4899' },
];

const getPersonTheme = (index) => PERSON_THEMES[index % PERSON_THEMES.length];

const MANUAL_STATUS_CODES = [
  'WFA',
  'WFH',
  'ClientSite',
  'HQ Office',
  'BPH Site',
  'SPRM Site',
  'JPS Office',
  'OT',
  'A (0900-2100)',
  'B (2100-0900)',
  'BA',
  'BB',
  'N (0900-1800)',
  'C',
  'AL',
  'EL',
  'MC',
  'MIA',
];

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

const focusStaffMatrix = (staff) => {
  searchQuery.value = staff.staff_name;
  viewMode.value = 'excel_matrix';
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
    status: MANUAL_STATUS_CODES.includes(dayObj.shift) ? dayObj.shift : '',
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

const countSpecialDays = (staff) => {
  let siteOrWfa = 0;
  let leaveOrOff = 0;
  let mia = 0;
  const siteBreakdown = {};

  (staff.days_data || []).forEach((d) => {
    const s = String(d.shift || '').trim();
    const u = s.toUpperCase();
    if (['WFA', 'WFH', 'CLIENTSITE', 'HQ OFFICE', 'BPH SITE', 'SPRM SITE', 'JPS OFFICE'].includes(u)) {
      siteOrWfa++;
      const shortName = shortShiftBadge(s) || s;
      siteBreakdown[shortName] = (siteBreakdown[shortName] || 0) + 1;
    } else if (['C', 'OFF', 'LEAVE', 'AL', 'EL', 'MC'].includes(u)) {
      leaveOrOff++;
    } else if (u === 'MIA') {
      mia++;
    }
  });

  const siteSummary = Object.entries(siteBreakdown)
    .map(([k, v]) => `${k}: ${v} hari`)
    .join(', ');

  const siteShortList = Object.keys(siteBreakdown).slice(0, 2).join('/');

  return { siteOrWfa, leaveOrOff, mia, siteSummary, siteShortList };
};

const shortShiftBadge = (shift) => {
  if (!shift) return '';
  const s = String(shift).trim();
  const u = s.toUpperCase();
  if (u === 'WFA') return 'WFA';
  if (u === 'WFH') return 'WFH';
  if (u === 'CLIENTSITE') return 'Client';
  if (u === 'HQ OFFICE') return 'HQ';
  if (u === 'BPH SITE') return 'BPH';
  if (u === 'SPRM SITE') return 'SPRM';
  if (u === 'JPS OFFICE') return 'JPS';
  if (u === 'MIA') return 'MIA';
  if (u === 'OT') return 'OT';
  if (u.startsWith('BA')) return 'BA';
  if (u.startsWith('BB')) return 'BB';
  if (u.startsWith('A')) return 'A';
  if (u.startsWith('B')) return 'B';
  if (u.startsWith('N')) return 'N';
  return '';
};

const shortEmptyShiftLabel = (shift) => {
  const s = String(shift || '').trim();
  const u = s.toUpperCase();
  if (u === 'CLIENTSITE') return 'Client';
  if (u === 'HQ OFFICE') return 'HQ';
  if (u === 'BPH SITE') return 'BPH';
  if (u === 'SPRM SITE') return 'SPRM';
  if (u === 'JPS OFFICE') return 'JPS';
  return s;
};

const cellBgStyle = (dayObj) => {
  const s = String(dayObj.shift || '').trim().toUpperCase();
  if (s === 'MIA' || dayObj.is_late) return 'background:#fef2f2;color:#b91c1c';
  if (s === 'MISSING OUT') return 'background:#fffbeb;color:#b45309';
  if (['LEAVE', 'AL', 'EL', 'MC', 'WFH', 'WFA', 'CLIENTSITE', 'HQ OFFICE', 'BPH SITE', 'SPRM SITE', 'JPS OFFICE'].includes(s)) {
    return 'background:#f0fdfa;color:#0f766e';
  }
  if ((dayObj.ot_minutes || 0) > 0 || s === 'OT') return 'background:#f5f3ff;color:#6d28d9';
  if (!dayObj.in && !dayObj.out) return 'background:#ffffff';
  if (s.startsWith('A')) return 'background:#eff6ff;color:#1d4ed8';
  if (s.startsWith('B')) return 'background:#f5f3ff;color:#6d28d9';
  return 'background:#f0fdf4;color:#15803d';
};

const cellTooltip = (dayObj) => {
  const parts = [`Hari ${dayObj.day} (Klik untuk sunting)`];
  if (dayObj.shift) {
    parts.push(`Lokasi/Status: ${dayObj.shift}`);
  }
  if (dayObj.times && dayObj.times.length > 0) {
    parts.push(`Semua log mesin: ${dayObj.times.join(', ')}`);
  }
  if ((dayObj.ot_minutes || 0) > 0) {
    parts.push(`Tempoh OT Harian: ${dayObj.ot_label}`);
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

<style scoped>
/* JADUAL INDUK RINGKASAN (TANPA SKROL MENEGAK DALAMAN) */
.master-table-wrap {
  width: 100%;
  overflow-x: auto;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #ffffff;
}

.master-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 11.5px;
}

.master-table th {
  background: #f1f5f9;
  color: #1e293b;
  font-weight: 700;
  padding: 6px 7px;
  border-bottom: 2px solid #cbd5e1;
  border-right: 1px solid #e2e8f0;
  white-space: nowrap;
  font-size: 11px;
}

.master-table td {
  padding: 5px 7px;
  border-bottom: 1px solid rgba(148, 163, 184, 0.28);
  border-right: 1px solid rgba(148, 163, 184, 0.18);
  white-space: nowrap;
  color: #334155;
  transition: filter 0.12s ease;
}

.master-table tbody tr:hover td {
  filter: brightness(0.965);
}

/* JADUAL GRID EXCEL PADAT (COMPACT MATRIX 1-31 HARI, TANPA SKROL MENEGAK DALAMAN) */
.excel-matrix-wrap {
  width: 100%;
  overflow-x: auto;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #ffffff;
}

.excel-matrix {
  border-collapse: separate;
  border-spacing: 0;
  font-size: 10px;
  width: max-content;
}

.excel-matrix th,
.excel-matrix td {
  border-right: 1px solid #cbd5e1;
  border-bottom: 1px solid #cbd5e1;
}

.sticky-top-header {
  background: #f1f5f9;
  color: #1e293b;
  font-weight: 800;
  padding: 4px 2px;
  text-align: center;
  border-bottom: 2px solid #94a3b8 !important;
  font-size: 10.5px;
}

.day-header {
  width: 38px;
  min-width: 38px;
  max-width: 38px;
}

.sticky-col-id {
  position: sticky;
  left: 0;
  z-index: 12;
  width: 32px;
  min-width: 32px;
  max-width: 32px;
  text-align: center;
  font-weight: 700;
  color: #475569;
  padding: 3px 2px;
  font-size: 10px;
}

.sticky-col-name {
  position: sticky;
  left: 32px;
  z-index: 12;
  width: 105px;
  min-width: 105px;
  max-width: 105px;
  text-align: left;
  padding: 3px 6px;
  border-right: 2px solid #94a3b8 !important;
  white-space: normal;
  word-break: break-word;
}

.sticky-col-id.sticky-top-header,
.sticky-col-name.sticky-top-header {
  z-index: 25;
  background: #e2e8f0;
}

.matrix-day-cell {
  width: 38px;
  min-width: 38px;
  max-width: 48px;
  padding: 2px 1px;
  text-align: center;
  vertical-align: middle;
  cursor: pointer;
  line-height: 1.1;
  transition: filter 0.12s ease;
}

.matrix-day-cell:hover {
  filter: brightness(0.93);
  outline: 1.5px solid #3b82f6;
  outline-offset: -1.5px;
}

.cell-id {
  text-align: center;
  font-weight: 700;
  color: #475569;
  font-variant-numeric: tabular-nums;
}

.cell-name {
  text-align: left;
  font-weight: 800;
  color: #0f172a;
  text-transform: uppercase;
  letter-spacing: 0.2px;
}

.cell-name:hover {
  color: #1d4ed8;
  text-decoration: underline;
}

.cell-num {
  text-align: center;
  font-variant-numeric: tabular-nums;
}

.num-zero {
  color: #94a3b8;
  font-weight: 500;
}

.dept-select {
  padding: 2px 5px;
  font-size: 11px;
  font-weight: 700;
  color: #334155;
  background: rgba(255, 255, 255, 0.9);
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  cursor: pointer;
}

.dept-select-mini {
  padding: 1px 2px;
  font-size: 9.5px;
  font-weight: 700;
  color: #334155;
  background: rgba(255, 255, 255, 0.9);
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  cursor: pointer;
}

.badge-soft {
  display: inline-block;
  font-size: 9.5px;
  font-weight: 700;
  padding: 1px 5px;
  border-radius: 5px;
  white-space: nowrap;
}

.badge-neutral {
  background: rgba(255, 255, 255, 0.85);
  color: #475569;
  border: 1px solid #cbd5e1;
}

.badge-blue {
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #dbeafe;
}

.badge-green {
  background: #f0fdf4;
  color: #15803d;
  border: 1px solid #dcfce7;
}

.badge-purple {
  background: #f5f3ff;
  color: #6d28d9;
  border: 1px solid #ede9fe;
}

.badge-teal {
  background: #f0fdfa;
  color: #0f766e;
  border: 1px solid #ccfbf1;
}

.badge-amber {
  background: #fffbeb;
  color: #b45309;
  border: 1px solid #fef3c7;
}

.badge-danger {
  background: #fef2f2;
  color: #b91c1c;
  border: 1px solid #fee2e2;
}
</style>