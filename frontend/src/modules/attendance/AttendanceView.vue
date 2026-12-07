<template>
  <div style="display:flex;flex-direction:column;gap:10px">
    <!-- BAR KAWALAN UTAMA GABUNGAN (PADAT & JIMAT RUANG) -->
    <div class="card" style="padding:12px 16px;display:flex;flex-direction:column;gap:10px">
      <!-- Baris 1: Tajuk Ringkas + Kawalan Fail Excel -->
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
          <h3 style="margin:0;font-size:16px;color:#0f172a">Kehadiran &amp; Log Biometrik (IT &amp; HR)</h3>
          <span v-if="activeImport" class="pill blue" style="font-size:11px">{{ activeImport.period_label }}</span>
          <span style="font-size:11.5px;color:#64748b">
            • {{ filteredAttendLogs.length }} rekod pekerja (Klik nama untuk kalendar / klik angka untuk sunting)
          </span>
        </div>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
          <select
            v-if="imports.length > 0"
            v-model="selectedImportId"
            @change="fetchData(selectedImportId)"
            class="input"
            style="width:auto;min-width:190px;padding:5px 10px;font-size:12.5px"
          >
            <option v-for="imp in imports" :key="imp.id" :value="imp.id">
              {{ imp.file_name }} ({{ imp.period_label }})
            </option>
          </select>

          <label style="display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:600;cursor:pointer;background:#f1f5f9;color:#334155;padding:5px 9px;border-radius:7px">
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
          <button class="btn btn-sm btn-primary" :disabled="uploading" @click="$refs.fileInput.click()">
            {{ uploading ? 'Menyegerak...' : '⬆ Sync Excel' }}
          </button>

          <button
            v-if="activeImport"
            class="btn btn-sm"
            style="color:#b91c1c;border-color:#fecaca;background:#fef2f2;padding:5px 9px"
            @click="deleteImport(activeImport.id)"
          >
            Padam
          </button>
        </div>
      </div>

      <!-- Baris 2: Penukar Mod Jadual + Penapis Jabatan + Carian -->
      <div
        v-if="activeImport"
        style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;padding-top:8px;border-top:1px solid #e2e8f0"
      >
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px;font-size:11.5px">
          <div style="display:flex;align-items:center;gap:2px;background:#f1f5f9;padding:2px;border-radius:7px">
            <button
              class="btn btn-sm"
              style="border:none;padding:4px 10px;font-size:11.5px"
              :class="{ 'btn-primary': viewMode === 'master_table' }"
              @click="viewMode = 'master_table'"
            >
              📊 Jadual Semua Staf
            </button>
            <button
              class="btn btn-sm"
              style="border:none;padding:4px 10px;font-size:11.5px"
              :class="{ 'btn-primary': viewMode === 'calendar_cards' }"
              @click="viewMode = 'calendar_cards'"
            >
              📅 Kalendar 1–31 Hari
            </button>
          </div>

          <button class="btn btn-sm btn-primary" style="padding:4px 10px;font-size:11.5px" @click="openQuickReviseSelector">
            ✎ Kemas Kini Lokasi / Log HR
          </button>

          <template v-if="viewMode === 'calendar_cards'">
            <span style="color:#64748b;margin-left:4px">Petunjuk:</span>
            <span class="badge-soft badge-purple">OT Syif 24J</span>
            <span class="badge-soft badge-danger">LATE / MIA</span>
            <span class="badge-soft badge-amber">MISSED</span>
            <span class="badge-soft badge-teal">Site / WFA / Cuti</span>
          </template>
        </div>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px">
          <div style="display:flex;align-items:center;gap:2px;background:#f1f5f9;padding:2px;border-radius:7px">
            <button
              v-for="deptOpt in ['ALL', 'IT', 'HR']"
              :key="deptOpt"
              class="btn btn-sm"
              style="border:none;padding:3px 8px;font-size:11.5px"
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
            style="width:170px;padding:4px 9px;font-size:12px"
          />
        </div>
      </div>
    </div>

    <!-- MESEJ STATUS -->
    <div
      v-if="statusMessage"
      class="card"
      :style="{
        padding: '8px 14px',
        borderColor: statusError ? '#fca5a5' : '#86efac',
        background: statusError ? '#fef2f2' : '#f0fdf4',
        color: statusError ? '#991b1b' : '#166534',
        fontWeight: '600',
        fontSize: '12.5px'
      }"
    >
      {{ statusMessage }}
    </div>

    <!-- KEADAAN KOSONG -->
    <div v-if="!loading && !activeImport" class="card" style="text-align:center;padding:42px 20px">
      <div style="font-size:34px;margin-bottom:8px">📊</div>
      <h4 style="margin:0 0 6px;color:#0f172a">Tiada Rekod Kehadiran Disegerakkan Lagi</h4>
      <p style="margin:0 0 16px;color:#64748b;max-width:460px;margin-inline:auto;font-size:13px">
        Klik butang biru <strong>⬆ Sync Excel</strong> di penjuru kanan atas untuk memuat naik fail mesin biometrik terus ke portal.
      </p>
      <button class="btn btn-primary" @click="$refs.fileInput.click()">
        ⬆ Sync Raw Excel Sekarang
      </button>
    </div>

    <template v-if="activeImport">
      <!-- PAPARAN 1: JADUAL INDUK SEMUA PEKERJA (12 KOLUM PENUH SKRIN) -->
      <div v-if="viewMode === 'master_table'" class="card" style="padding:12px 14px">
        <div class="master-table-wrap">
          <table class="master-table">
            <thead>
              <tr>
                <th style="width:48px;text-align:center">ID</th>
                <th style="text-align:left">Nama Pekerja / Intern</th>
                <th style="width:82px;text-align:center">Jabatan</th>
                <th style="width:120px;text-align:center">Kategori Syif</th>
                <th style="width:74px;text-align:center">Hadir</th>
                <th style="width:84px;text-align:center">Jumlah Jam</th>
                <th style="width:100px;text-align:center">OT Bulanan</th>
                <th style="width:105px;text-align:center">Lewat</th>
                <th style="width:74px;text-align:center">Lupa Out</th>
                <th style="width:130px;text-align:center">Site / WFA</th>
                <th style="width:78px;text-align:center">Cuti / Off</th>
                <th style="width:58px;text-align:center">MIA</th>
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
                  title="Klik untuk buka Kalendar 1–31 Hari staf ini"
                  @click="focusStaffCalendar(staff)"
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

                <td
                  class="cell-num clickable-cell"
                  style="font-weight:700;color:#15803d"
                  title="Klik untuk sunting rekod staf ini"
                  @click="openReviseModal(staff, staff.days_data?.[0] || { day: 1 })"
                >
                  {{ staff.summary_data?.calc_present_days ?? 0 }} hari
                </td>

                <td
                  class="cell-num clickable-cell"
                  style="font-weight:700;color:#0f172a"
                  title="Klik untuk sunting rekod staf ini"
                  @click="openReviseModal(staff, staff.days_data?.[0] || { day: 1 })"
                >
                  {{ staff.summary_data?.calc_total_hours ?? '00:00' }}
                </td>

                <td
                  class="cell-num clickable-cell"
                  title="Klik untuk sunting OT staf ini"
                  @click="openReviseModal(staff, staff.days_data?.[0] || { day: 1 })"
                >
                  <span
                    v-if="staff.summary_data?.ot_eligible && (staff.summary_data?.calc_ot_days ?? 0) > 0"
                    style="font-weight:700;color:#6d28d9"
                  >
                    {{ staff.summary_data?.calc_ot_hours ?? '0j 00m' }}
                  </span>
                  <span v-else-if="staff.summary_data?.ot_eligible" class="num-zero">0j 00m</span>
                  <span v-else class="num-zero">—</span>
                </td>

                <td
                  class="cell-num clickable-cell"
                  title="Klik untuk semak / betulkan lewat"
                  @click="openReviseModal(staff, staff.days_data?.[0] || { day: 1 })"
                >
                  <span
                    v-if="(staff.summary_data?.calc_late_days ?? 0) > 0"
                    style="font-weight:700;color:#b91c1c"
                  >
                    {{ staff.summary_data.calc_late_days }}x ({{ staff.summary_data.calc_late_mins }}m)
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td
                  class="cell-num clickable-cell"
                  title="Klik untuk semak / betulkan lupa clock-out"
                  @click="openReviseModal(staff, staff.days_data?.[0] || { day: 1 })"
                >
                  <span
                    v-if="(staff.summary_data?.calc_missing_out ?? 0) > 0"
                    style="font-weight:700;color:#b45309"
                  >
                    {{ staff.summary_data.calc_missing_out }}h
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td
                  class="cell-num clickable-cell"
                  :title="countSpecialDays(staff).siteSummary || 'Klik untuk kemaskini lokasi Site / WFA'"
                  @click="openReviseModal(staff, staff.days_data?.[0] || { day: 1 })"
                >
                  <span
                    v-if="countSpecialDays(staff).siteOrWfa > 0"
                    class="badge-soft badge-teal"
                  >
                    {{ countSpecialDays(staff).siteOrWfa }}h ({{ countSpecialDays(staff).siteShortList }})
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td
                  class="cell-num clickable-cell"
                  title="Klik untuk kemaskini Cuti / Off Day"
                  @click="openReviseModal(staff, staff.days_data?.[0] || { day: 1 })"
                >
                  <span
                    v-if="countSpecialDays(staff).leaveOrOff > 0"
                    style="font-weight:600;color:#334155"
                  >
                    {{ countSpecialDays(staff).leaveOrOff }}h
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td
                  class="cell-num clickable-cell"
                  title="Klik untuk kemaskini status MIA"
                  @click="openReviseModal(staff, staff.days_data?.[0] || { day: 1 })"
                >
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
                <td colspan="12" style="text-align:center;padding:24px;color:#64748b">
                  Tiada rekod pekerja ditemui untuk carian ini.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- PAPARAN 2: KALENDAR 1-31 HARI TERPERINCI (DENGAN PAPARAN PERNYATAAN CATATAN HR) -->
      <div v-else style="display:flex;flex-direction:column;gap:10px">
        <div
          v-for="(staff, sIdx) in filteredAttendLogs"
          :key="staff.id"
          class="card staff-calendar-card"
          :style="{
            backgroundColor: getPersonTheme(sIdx).bg,
            borderLeft: '5px solid ' + getPersonTheme(sIdx).border
          }"
        >
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;padding-bottom:8px;border-bottom:1px solid rgba(148,163,184,0.3)">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
              <span class="badge-soft badge-blue">ID: {{ staff.device_user_id }}</span>
              <strong style="font-size:14px;color:#0f172a;text-transform:uppercase">{{ staff.staff_name }}</strong>

              <select
                :value="staff.department"
                @change="updateStaffDepartment(staff, $event.target.value)"
                class="dept-select"
              >
                <option value="IT">Dept: IT</option>
                <option value="HR">Dept: HR</option>
              </select>

              <span
                v-if="staff.summary_data?.ot_eligible"
                class="badge-soft badge-purple"
              >
                Syif 24J • Layak OT
              </span>
              <span v-else class="badge-soft badge-neutral">
                Pejabat 9–6 • Tiada OT
              </span>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:6px;font-size:11.5px">
              <span class="badge-soft badge-green">Hadir: {{ staff.summary_data?.calc_present_days ?? 0 }}h</span>
              <span class="badge-soft badge-blue">Jam: {{ staff.summary_data?.calc_total_hours ?? '00:00' }}</span>
              <span
                v-if="staff.summary_data?.ot_eligible"
                class="badge-soft badge-purple"
              >
                OT: {{ staff.summary_data?.calc_ot_hours ?? '0j 00m' }} ({{ staff.summary_data?.calc_ot_days ?? 0 }}h)
              </span>
              <span
                v-if="(staff.summary_data?.calc_late_days ?? 0) > 0"
                class="badge-soft badge-danger"
              >
                Lewat: {{ staff.summary_data.calc_late_days }}x ({{ staff.summary_data.calc_late_mins }}m)
              </span>
              <span v-if="(staff.summary_data?.calc_missing_out ?? 0) > 0" class="badge-soft badge-amber">
                Lupa Out: {{ staff.summary_data.calc_missing_out }}h
              </span>
            </div>
          </div>

          <table class="data" style="min-width:1420px;text-align:center;border:1px solid #cbd5e1;background:#ffffff">
            <thead>
              <tr>
                <th
                  v-for="d in staff.days_data"
                  :key="'h-' + d.day"
                  style="text-align:center;padding:5px 3px;border-right:1px solid #e2e8f0;min-width:48px;font-size:11.5px;background:#f8fafc;color:#334155"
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
                  style="padding:5px 3px;border-right:1px solid #e2e8f0;vertical-align:top;font-size:11px;line-height:1.3;cursor:pointer;max-width:72px"
                  :style="cellBgStyle(d)"
                  :title="cellTooltip(d)"
                >
                  <div v-if="d.is_revised" style="font-size:9px;font-weight:800;color:#0f766e">✎ REV</div>

                  <template v-if="d.in || d.out">
                    <div
                      v-if="shortShiftBadge(d.shift)"
                      style="font-size:8px;font-weight:800;opacity:0.9;margin-bottom:1px"
                    >
                      [{{ shortShiftBadge(d.shift) }}]
                    </div>
                    <div style="font-weight:700;font-family:monospace">
                      {{ d.in || '--:--' }}
                    </div>
                    <div style="font-weight:600;font-family:monospace;opacity:0.9">
                      {{ d.out || 'MISSED' }}
                    </div>
                    <div
                      v-if="(d.ot_minutes || 0) > 0"
                      style="font-size:8px;font-weight:800;color:#6d28d9;margin-top:2px;background:rgba(255,255,255,0.85);border-radius:4px;padding:1px 2px"
                    >
                      OT +{{ d.ot_label }}
                    </div>
                    <div
                      v-else-if="d.is_late"
                      style="font-size:8px;font-weight:800;color:#b91c1c;margin-top:2px"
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

                  <template v-else-if="d.shift && !['OFF', 'C'].includes(d.shift)">
                    <div style="font-weight:700;font-size:9.5px;padding:3px 1px 1px;line-height:1.15">
                      {{ shortEmptyShiftLabel(d.shift) }}
                    </div>
                  </template>

                  <span v-else style="color:#94a3b8;font-size:10px">{{ d.shift === 'C' ? 'C' : '+' }}</span>

                  <!-- PAPAR PERNYATAAN CATATAN HR TERUS DALAM PETAK -->
                  <div
                    v-if="d.remark"
                    style="font-size:8.5px;font-weight:700;color:#1e293b;background:rgba(255,255,255,0.85);border:1px solid rgba(148,163,184,0.4);border-radius:4px;padding:1px 3px;margin-top:3px;white-space:normal;word-break:break-word;line-height:1.15"
                  >
                    {{ d.remark }}
                  </div>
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

const focusStaffCalendar = (staff) => {
  searchQuery.value = staff.staff_name;
  viewMode.value = 'calendar_cards';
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
  if (u === 'CLIENTSITE') return 'Client Site';
  if (u === 'HQ OFFICE') return 'HQ Office';
  if (u === 'BPH SITE') return 'BPH Site';
  if (u === 'SPRM SITE') return 'SPRM Site';
  if (u === 'JPS OFFICE') return 'JPS Office';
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
.master-table-wrap {
  width: 100%;
  overflow-x: auto;
  border: 1px solid #cbd5e1;
  border-radius: 9px;
  background: #ffffff;
}

.master-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 12px;
}

.master-table th {
  background: #f1f5f9;
  color: #1e293b;
  font-weight: 700;
  padding: 8px 8px;
  border-bottom: 2px solid #cbd5e1;
  border-right: 1px solid #e2e8f0;
  white-space: nowrap;
  font-size: 11.5px;
}

.master-table td {
  padding: 7px 8px;
  border-bottom: 1px solid rgba(148, 163, 184, 0.28);
  border-right: 1px solid rgba(148, 163, 184, 0.18);
  white-space: nowrap;
  color: #334155;
  transition: filter 0.12s ease;
}

.master-table tbody tr:hover td {
  filter: brightness(0.965);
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

.clickable-cell {
  cursor: pointer;
}

.num-zero {
  color: #94a3b8;
  font-weight: 500;
}

.dept-select {
  padding: 2px 6px;
  font-size: 11px;
  font-weight: 700;
  color: #334155;
  background: rgba(255, 255, 255, 0.88);
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  cursor: pointer;
}

.badge-soft {
  display: inline-block;
  font-size: 10px;
  font-weight: 700;
  padding: 2px 6px;
  border-radius: 6px;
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

.staff-calendar-card {
  padding: 12px 14px;
  overflow-x: auto;
}
</style>