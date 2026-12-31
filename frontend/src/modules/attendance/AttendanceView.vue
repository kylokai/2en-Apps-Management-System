<template>
  <div style="display:flex;flex-direction:column;gap:8px">
    <!-- MAIN CONTROL BAR -->
    <div class="card" style="padding:10px 14px;display:flex;flex-direction:column;gap:8px">
      <!-- Row 1: Title & Period -->
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px">
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:7px">
          <h3 style="margin:0;font-size:15px;color:#0f172a">Attendance &amp; Biometric Logs (IT &amp; HR)</h3>
          <span v-if="activeImport" class="pill blue" style="font-size:10.5px;padding:2px 8px">{{ activeImport.period_label }}</span>
          <span style="font-size:11px;color:#64748b">
            • {{ filteredAttendLogs.length }} employee records
            <template v-if="viewMode === 'master_table'">
              (Click a name to open the 1–31 Day Grid)
            </template>
            <template v-else>
              (Click any date cell to edit)
            </template>
          </span>
        </div>
      </div>

      <!-- Row 2: File Selector + Merge Checkbox + Delete + Import Excel -->
      <div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding-top:6px;border-top:1px solid #f1f5f9">
        <select
          v-if="imports.length > 0"
          v-model="selectedImportId"
          @change="fetchData(selectedImportId)"
          class="input"
          style="width:auto;min-width:210px;padding:4px 8px;font-size:12px"
        >
          <option v-for="imp in imports" :key="imp.id" :value="imp.id">
            {{ imp.file_name }} ({{ imp.period_label }})
          </option>
        </select>

        <label
          style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;cursor:pointer;background:#f1f5f9;color:#334155;padding:5px 9px;border-radius:6px"
          title="Merge logs from multiple devices for the same month without overwriting manual HR revisions"
        >
          <input type="checkbox" v-model="overwriteSameMonth" />
          Merge / Replace same month
        </label>

        <button
          v-if="activeImport"
          class="btn btn-sm"
          style="display:inline-flex;align-items:center;gap:5px;color:#b91c1c;border-color:#fecaca;background:#fef2f2;padding:5px 10px;font-size:11.5px"
          @click="deleteImport(activeImport.id)"
        >
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="3 6 5 6 21 6" />
            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
            <line x1="10" y1="11" x2="10" y2="17" />
            <line x1="14" y1="11" x2="14" y2="17" />
          </svg>
          <span>Delete</span>
        </button>

        <div style="margin-left:auto;display:flex;align-items:center">
          <button
            class="btn btn-sm btn-primary"
            style="display:inline-flex;align-items:center;gap:5px;padding:5px 12px;font-size:11.5px"
            @click="openImportModal"
          >
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
              <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
              <polyline points="17 8 12 3 7 8" />
              <line x1="12" y1="3" x2="12" y2="15" />
            </svg>
            <span>Import Excel</span>
          </button>
        </div>
      </div>

      <!-- Row 3: Filters & Update HR Log -->
      <div
        v-if="activeImport"
        style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px;padding-top:7px;border-top:1px solid #e2e8f0"
      >
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px">
          <select
            v-model="selectedDept"
            class="input"
            style="width:auto;padding:4px 9px;font-size:11.5px;font-weight:600;cursor:pointer"
            title="Filter by department"
          >
            <option value="ALL">Dept: All</option>
            <option value="IT">Dept: IT</option>
            <option value="HR">Dept: HR</option>
          </select>

          <select
            v-model="sortBy"
            class="input"
            style="width:auto;padding:4px 9px;font-size:11.5px;cursor:pointer"
            title="Sort employee list"
          >
            <option value="name_asc">Sort: Name (A–Z)</option>
            <option value="name_desc">Sort: Name (Z–A)</option>
            <option value="id_asc">Sort: ID (1–9)</option>
          </select>

          <input
            v-model="searchQuery"
            type="text"
            class="input"
            placeholder="Search name / ID..."
            style="width:170px;padding:4px 9px;font-size:11.5px"
          />
        </div>

        <button
          class="btn btn-sm btn-primary"
          style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;font-size:11.5px"
          @click="openQuickReviseSelector"
        >
          <svg width="12.5" height="12.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
          </svg>
          <span>Update HR Log</span>
        </button>
      </div>
    </div>

    <!-- STATUS MESSAGE -->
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

    <!-- COMPACT STATUS LEGEND (1 ROW + TOOLTIPS) -->
    <div v-if="activeImport" class="card color-legend-footer">
      <span style="font-size:11px;font-weight:700;color:#334155">Status:</span>
      <span class="badge-soft badge-green" style="cursor:help" title="On-time clock-in & clock-out (09:00–18:00)">Normal</span>
      <span class="badge-soft badge-blue" style="cursor:help" title="12-hour day shift (09:00–21:00)">Shift A</span>
      <span class="badge-soft badge-purple" style="cursor:help" title="Night shift (21:00–09:00) or overtime">OT / Shift B</span>
      <span class="badge-soft badge-danger" style="cursor:help" title="Late clock-in (after 09:00 / 21:00) or absent without notice">Late / MIA</span>
      <span class="badge-soft badge-amber" style="cursor:help" title="Missing clock-out record">Missed</span>
      <span class="badge-soft badge-teal" style="cursor:help" title="Client site duty, WFA/WFH, or approved leave">Site / WFA / Leave</span>
    </div>

    <!-- EMPTY STATE -->
    <div v-if="!loading && !activeImport" class="card" style="text-align:center;padding:38px 20px">
      <div style="display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:12px;background:#eff6ff;color:#2563eb;margin-bottom:10px">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
          <polyline points="14 2 14 8 20 8" />
          <line x1="16" y1="13" x2="8" y2="13" />
          <line x1="16" y1="17" x2="8" y2="17" />
          <polyline points="10 9 9 9 8 9" />
        </svg>
      </div>
      <h4 style="margin:0 0 6px;color:#0f172a">No Attendance Records Imported Yet</h4>
      <p style="margin:0 0 14px;color:#64748b;max-width:460px;margin-inline:auto;font-size:12.5px">
        Click the blue <strong>Import Excel</strong> button to upload one or multiple biometric files at once (e.g., 4 HQ device files) and map employee names.
      </p>
      <button
        class="btn btn-primary"
        style="display:inline-flex;align-items:center;gap:6px"
        @click="openImportModal"
      >
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
          <polyline points="17 8 12 3 7 8" />
          <line x1="12" y1="3" x2="12" y2="15" />
        </svg>
        <span>Import Excel Now</span>
      </button>
    </div>

    <!-- MAIN TABLE CONTAINER WITH TABS -->
    <div v-if="activeImport" class="card" style="padding:0;overflow:hidden">
      <div class="table-tabs-bar">
        <div class="table-tabs-list">
          <button
            class="table-tab-btn"
            :class="{ active: viewMode === 'master_table' }"
            @click="viewMode = 'master_table'"
          >
            <svg width="13.5" height="13.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <line x1="18" y1="20" x2="18" y2="10" />
              <line x1="12" y1="20" x2="12" y2="4" />
              <line x1="6" y1="20" x2="6" y2="14" />
            </svg>
            <span>All Staff Summary</span>
          </button>

          <button
            class="table-tab-btn"
            :class="{ active: viewMode === 'excel_matrix' }"
            @click="viewMode = 'excel_matrix'"
          >
            <svg width="13.5" height="13.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
              <line x1="16" y1="2" x2="16" y2="6" />
              <line x1="8" y1="2" x2="8" y2="6" />
              <line x1="3" y1="10" x2="21" y2="10" />
            </svg>
            <span>Excel Grid (Days 1–31)</span>
          </button>
        </div>
      </div>

      <!-- VIEW 1: MASTER SUMMARY TABLE -->
      <div v-if="viewMode === 'master_table'" style="padding:10px 12px">
        <div class="master-table-wrap">
          <table class="master-table">
            <thead>
              <tr>
                <th style="width:44px;text-align:center">ID</th>
                <th style="text-align:left">Employee / Intern Name</th>
                <th style="width:76px;text-align:center">Dept</th>
                <th style="width:112px;text-align:center">Shift Type</th>
                <th style="width:68px;text-align:center">Present</th>
                <th style="width:78px;text-align:center">Total Hrs</th>
                <th style="width:94px;text-align:center">Monthly OT</th>
                <th style="width:98px;text-align:center">Late</th>
                <th style="width:68px;text-align:center">Missed Out</th>
                <th style="width:120px;text-align:center">Site / WFA</th>
                <th style="width:72px;text-align:center">Leave / Off</th>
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
                  title="Click to open Excel Grid (Days 1–31) for this employee"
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
                    24H Shift • OT
                  </span>
                  <span v-else class="badge-soft badge-neutral">
                    Office 9–6
                  </span>
                </td>

                <td class="cell-num" style="font-weight:700;color:#15803d">
                  {{ staff.summary_data?.calc_present_days ?? 0 }}d
                </td>

                <td class="cell-num" style="font-weight:700;color:#0f172a">
                  {{ staff.summary_data?.calc_total_hours ?? '00:00' }}
                </td>

                <td class="cell-num">
                  <span
                    v-if="staff.summary_data?.ot_eligible && (staff.summary_data?.calc_ot_days ?? 0) > 0"
                    style="font-weight:700;color:#6d28d9"
                  >
                    {{ staff.summary_data?.calc_ot_hours ?? '0h 00m' }}
                  </span>
                  <span v-else-if="staff.summary_data?.ot_eligible" class="num-zero">0h 00m</span>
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
                    {{ staff.summary_data.calc_missing_out }}d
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
                    {{ countSpecialDays(staff).siteOrWfa }}d ({{ countSpecialDays(staff).siteShortList }})
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td class="cell-num">
                  <span
                    v-if="countSpecialDays(staff).leaveOrOff > 0"
                    style="font-weight:600;color:#334155"
                  >
                    {{ countSpecialDays(staff).leaveOrOff }}d
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>

                <td class="cell-num">
                  <span
                    v-if="countSpecialDays(staff).mia > 0"
                    style="font-weight:700;color:#b91c1c"
                  >
                    {{ countSpecialDays(staff).mia }}d
                  </span>
                  <span v-else class="num-zero">0</span>
                </td>
              </tr>

              <tr v-if="filteredAttendLogs.length === 0">
                <td colspan="12" style="text-align:center;padding:20px;color:#64748b">
                  No employee records found for this search.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- VIEW 2: COMPACT EXCEL GRID (DAYS 1–31) -->
      <div v-else style="padding:10px 12px">
        <div class="excel-matrix-wrap">
          <table class="excel-matrix">
            <thead>
              <tr>
                <th class="sticky-col-id sticky-top-header">ID</th>
                <th class="sticky-col-name sticky-top-header">Employee Name</th>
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
                <td
                  class="sticky-col-id"
                  :style="{
                    backgroundColor: getPersonTheme(sIdx).bg,
                    borderLeft: '3px solid ' + getPersonTheme(sIdx).border
                  }"
                >
                  {{ staff.device_user_id }}
                </td>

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
                      24H Shift
                    </span>
                    <span v-else style="font-size:8px;color:#64748b">
                      9–6
                    </span>
                  </div>
                </td>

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

                <td
                  v-for="d in staff.days_data"
                  :key="'mc-' + staff.id + '-' + d.day"
                  class="matrix-day-cell"
                  :style="cellBgStyle(d)"
                  :title="cellTooltip(d)"
                  @click="openReviseModal(staff, d, true)"
                >
                  <div
                    v-if="d.is_revised"
                    style="display:inline-flex;align-items:center;justify-content:center;gap:1px;font-size:7px;font-weight:800;color:#0f766e;line-height:1"
                  >
                    <svg width="7" height="7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z" />
                    </svg>
                    <span>REV</span>
                  </div>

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
                  No employee records found for this search.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MULTI-FILE IMPORT & MERGE MODAL -->
    <div
      v-if="importModal.open"
      style="position:fixed;inset:0;background:rgba(15,23,42,0.55);display:flex;align-items:center;justify-content:center;z-index:1000;padding:16px"
      @click.self="closeImportModal"
    >
      <div class="card" style="width:100%;max-width:740px;max-height:90vh;overflow-y:auto;display:flex;flex-direction:column;gap:14px">
        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e2e8f0;padding-bottom:10px">
          <div>
            <h4 style="margin:0;color:#0f172a;font-size:15px">
              {{ importModal.step === 1 ? 'Import Attendance Excel Files' : 'Review, Filter & Merge Employees' }}
            </h4>
            <div style="font-size:11.5px;color:#64748b;margin-top:2px">
              <template v-if="importModal.step === 1">
                Upload one or multiple Excel files at once (e.g., 4 HQ device files) and label this import
              </template>
              <template v-else>
                Showing {{ filteredHumanizeEntries.length }} of {{ importModal.humanizeEntries.length }} records from {{ importModal.files.length }} Excel file(s)
              </template>
            </div>
          </div>

          <button
            class="btn btn-sm"
            style="display:inline-flex;align-items:center;justify-content:center;padding:5px 8px"
            title="Close"
            @click="closeImportModal"
          >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
              <line x1="18" y1="6" x2="6" y2="18" />
              <line x1="6" y1="6" x2="18" y2="18" />
            </svg>
          </button>
        </div>

        <!-- STEP 1: FILE UPLOAD -->
        <template v-if="importModal.step === 1">
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">
              Import Record Label
            </label>
            <input
              v-model="importModal.customLabel"
              type="text"
              class="input"
              placeholder="e.g., HQ Merged (4 Devices) - Nov 2026"
            />
          </div>

          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">
              Upload Excel Files (.xls, .xlsx, .csv)
            </label>
            <input
              ref="modalFileInput"
              type="file"
              accept=".xls,.xlsx,.csv"
              multiple
              style="display:none"
              @change="onModalFilesSelected"
            />
            <div
              class="dropzone-box"
              :class="{ dragging: importModal.isDragging }"
              @dragover.prevent="importModal.isDragging = true"
              @dragleave.prevent="importModal.isDragging = false"
              @drop.prevent="onModalFilesDropped"
              @click="$refs.modalFileInput.click()"
            >
              <div style="display:inline-flex;align-items:center;justify-content:center;width:40px;height:40px;border-radius:10px;background:#eff6ff;color:#2563eb;margin-bottom:6px">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                  <polyline points="17 8 12 3 7 8" />
                  <line x1="12" y1="3" x2="12" y2="15" />
                </svg>
              </div>
              <div style="font-size:13px;font-weight:700;color:#1e293b">
                Drag &amp; drop Excel files here, or click to browse
              </div>
              <div style="font-size:11.5px;color:#64748b;margin-top:2px">
                You can select multiple files at once or add more files step by step
              </div>
            </div>
          </div>

          <div v-if="importModal.files.length > 0">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px">
              <span style="font-size:12px;font-weight:700;color:#334155">
                Selected Files ({{ importModal.files.length }})
              </span>
              <button
                class="btn btn-sm"
                style="font-size:11px;padding:2px 8px"
                @click="$refs.modalFileInput.click()"
              >
                + Add More Files
              </button>
            </div>

            <div class="master-table-wrap">
              <table class="master-table">
                <thead>
                  <tr>
                    <th style="text-align:left">File Name</th>
                    <th style="width:100px;text-align:center">Size</th>
                    <th style="width:76px;text-align:center">Action</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(f, idx) in importModal.files" :key="f.name + '-' + idx">
                    <td style="font-weight:600;color:#0f172a;white-space:normal;word-break:break-word">
                      {{ f.name }}
                    </td>
                    <td style="text-align:center;color:#475569;font-variant-numeric:tabular-nums">
                      {{ formatFileSize(f.size) }}
                    </td>
                    <td style="text-align:center">
                      <button
                        class="btn btn-sm"
                        style="display:inline-flex;align-items:center;justify-content:center;color:#b91c1c;border-color:#fecaca;background:#fef2f2;padding:4px 7px"
                        title="Remove file"
                        @click="removeModalFile(idx)"
                      >
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                          <polyline points="3 6 5 6 21 6" />
                          <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
                          <line x1="10" y1="11" x2="10" y2="17" />
                          <line x1="14" y1="11" x2="14" y2="17" />
                        </svg>
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div
            v-if="importModal.error"
            style="background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;padding:7px 10px;border-radius:6px;font-size:12px;font-weight:600"
          >
            {{ importModal.error }}
          </div>

          <div style="display:flex;justify-content:flex-end;gap:8px;border-top:1px solid #e2e8f0;padding-top:10px">
            <button class="btn" @click="closeImportModal">Cancel</button>
            <button
              class="btn btn-primary"
              :disabled="importModal.files.length === 0 || importModal.previewing"
              @click="goToHumanizeStep"
            >
              {{ importModal.previewing ? 'Scanning Employees...' : 'Next: Review & Merge Names' }}
            </button>
          </div>
        </template>

        <!-- STEP 2: REVIEW, FILTER & MERGE (MyPelantikan Style) -->
        <template v-else>
          <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;padding:8px 11px;border-radius:7px;font-size:11.5px;line-height:1.45">
            <strong>Merge Guide:</strong> Check the employees to import. Click <strong>Edit</strong> to standardize names or merge duplicates across files. Mappings are saved for future imports.
          </div>

          <!-- Full-width Search Bar -->
          <input
            v-model="importModal.searchFilter"
            type="text"
            class="input"
            placeholder="Search name or device ID..."
            style="width:100%;padding:7px 12px;font-size:12px"
          />

          <!-- Select All Checkbox + With Logs Only Toggle + Selected Count -->
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;padding:0 2px">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px">
              <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:#334155;cursor:pointer">
                <input
                  type="checkbox"
                  :checked="isAllFilteredSelected"
                  @change="toggleSelectAllFiltered($event.target.checked)"
                />
                <span>Select All ({{ filteredHumanizeEntries.length }})</span>
              </label>

              <label
                style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;color:#1d4ed8;background:#eff6ff;border:1px solid #bfdbfe;padding:3px 9px;border-radius:999px;cursor:pointer"
                title="Show or select only employees with attendance logs this month"
              >
                <input
                  type="checkbox"
                  v-model="importModal.withLogsOnly"
                  @change="onWithLogsOnlyChange"
                />
                <span>With Logs Only</span>
              </label>

              <button
                v-if="hasAnyRegisteredStaff"
                class="btn btn-sm"
                style="font-size:11px;padding:2px 8px;border-radius:999px"
                title="Select only employees registered in the system"
                @click="selectOnlyRegistered"
              >
                Registered Only
              </button>
            </div>

            <span style="font-size:12px;font-weight:600;color:#64748b">
              {{ selectedHumanizeCount }} selected
            </span>
          </div>

          <div class="master-table-wrap" style="max-height:340px;overflow-y:auto">
            <table class="master-table">
              <thead>
                <tr>
                  <th style="width:36px;text-align:center"></th>
                  <th style="text-align:left">Original Name</th>
                  <th style="width:165px;text-align:left">Source Files</th>
                  <th style="text-align:left">Standard Name</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(item, idx) in filteredHumanizeEntries"
                  :key="item.raw_key + '-' + idx"
                  :style="{ opacity: item.include ? 1 : 0.48, backgroundColor: item.is_registered ? '#f0fdf4' : '#ffffff' }"
                >
                  <td style="text-align:center">
                    <input type="checkbox" v-model="item.include" />
                  </td>
                  <td style="white-space:normal">
                    <div style="display:flex;align-items:center;gap:5px;flex-wrap:wrap">
                      <span style="font-weight:700;color:#0f172a">{{ item.raw_name }}</span>
                      <span v-if="item.is_registered" class="badge-soft badge-green" style="font-size:8.5px">Registered</span>
                      <span v-else-if="(item.active_days || 0) > 0" class="badge-soft badge-blue" style="font-size:8.5px">{{ item.active_days }}d log</span>
                      <span v-else class="badge-soft badge-neutral" style="font-size:8.5px">0 log</span>
                    </div>
                    <div style="font-size:10px;color:#64748b">Device ID: {{ item.device_ids.join(', ') }}</div>
                  </td>
                  <td style="font-size:10.5px;color:#475569;white-space:normal;word-break:break-word">
                    {{ item.sources.join(', ') }}
                  </td>
                  <td>
                    <!-- VIEW MODE + EDIT BUTTON -->
                    <div
                      v-if="!item.is_editing"
                      style="display:flex;align-items:center;justify-content:space-between;gap:8px"
                    >
                      <span style="font-weight:700;font-size:11.5px;color:#0f172a;text-transform:uppercase">
                        {{ item.target_name || item.raw_name }}
                      </span>

                      <button
                        type="button"
                        class="btn btn-sm"
                        style="display:inline-flex;align-items:center;gap:4px;padding:3px 8px;font-size:10.5px;background:#f8fafc;border-color:#cbd5e1;color:#334155;flex-shrink:0"
                        title="Edit or merge this employee's standard name"
                        @click="openNameEdit(item)"
                      >
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                          <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                          <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
                        </svg>
                        <span>Edit</span>
                      </button>
                    </div>

                    <!-- EDIT MODE WITH CUSTOM SEARCH AUTOCOMPLETE -->
                    <div v-else style="display:flex;flex-direction:column;gap:4px">
                      <div style="display:flex;align-items:center;gap:4px">
                        <input
                          v-model="item.target_name"
                          type="text"
                          class="input"
                          style="padding:3px 7px;font-size:11.5px;font-weight:700;text-transform:uppercase"
                          placeholder="Standard name..."
                          @keyup.enter="item.is_editing = false"
                        />
                        <button
                          type="button"
                          class="btn btn-sm btn-primary"
                          style="padding:3px 9px;font-size:10.5px;flex-shrink:0"
                          @click="item.is_editing = false"
                        >
                          Done
                        </button>
                      </div>

                      <div v-if="uniqueTargetNames.length > 1" style="position:relative">
                        <input
                          v-model="item.mergeSearch"
                          type="text"
                          class="input"
                          style="padding:4px 8px;font-size:11px;color:#334155;background:#f8fafc;width:100%"
                          placeholder="Type to search & merge..."
                          @keydown.enter.prevent="applyFirstMatch(item)"
                        />

                        <!-- White autocomplete dropdown shown only while typing -->
                        <div
                          v-if="item.mergeSearch && item.mergeSearch.trim().length > 0"
                          style="position:absolute;top:100%;left:0;right:0;z-index:50;background:#ffffff;border:1px solid #cbd5e1;border-radius:6px;margin-top:2px;max-height:140px;overflow-y:auto;box-shadow:0 6px 16px rgba(15,23,42,0.12)"
                        >
                          <div
                            v-for="tName in getFilteredMergeNames(item.mergeSearch)"
                            :key="tName"
                            @mousedown.prevent="selectMergeName(item, tName)"
                            style="padding:5px 9px;font-size:11px;font-weight:600;color:#1e293b;cursor:pointer;border-bottom:1px solid #f1f5f9"
                            @mouseover="$event.currentTarget.style.background = '#eff6ff'"
                            @mouseleave="$event.currentTarget.style.background = '#ffffff'"
                          >
                            {{ tName }}
                          </div>

                          <div
                            v-if="getFilteredMergeNames(item.mergeSearch).length === 0"
                            style="padding:6px 9px;font-size:11px;color:#94a3b8"
                          >
                            No matching name found.
                          </div>
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>

                <tr v-if="filteredHumanizeEntries.length === 0">
                  <td colspan="4" style="text-align:center;padding:20px;color:#64748b">
                    No matching employee names found.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div
            v-if="importModal.error"
            style="background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;padding:7px 10px;border-radius:6px;font-size:12px;font-weight:600"
          >
            {{ importModal.error }}
          </div>

          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;border-top:1px solid #e2e8f0;padding-top:10px">
            <button class="btn" :disabled="uploading" @click="importModal.step = 1">
              Back to Files
            </button>
            <div style="display:flex;gap:8px">
              <button class="btn" :disabled="uploading" @click="closeImportModal">Cancel</button>
              <button
                class="btn btn-primary"
                :disabled="uploading || selectedHumanizeCount === 0"
                @click="submitFinalImport"
              >
                {{ uploading ? 'Saving & Merging...' : `Confirm & Import (${selectedHumanizeCount})` }}
              </button>
            </div>
          </div>
        </template>
      </div>
    </div>

    <!-- MANUAL HR REVISION MODAL -->
    <div
      v-if="reviseModal.open"
      style="position:fixed;inset:0;background:rgba(15,23,42,0.5);display:flex;align-items:center;justify-content:center;z-index:1000;padding:16px"
      @click.self="reviseModal.open = false"
    >
      <div class="card" style="width:100%;max-width:470px;display:flex;flex-direction:column;gap:14px">
        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e2e8f0;padding-bottom:10px">
          <div>
            <h4 style="margin:0;color:#0f172a">Update Log &amp; Duty Location (HR)</h4>
            <div style="font-size:12px;color:#64748b;margin-top:2px">
              Set site/office location, roster shift, or adjust attendance time
            </div>
          </div>
          <button
            class="btn btn-sm"
            style="display:inline-flex;align-items:center;justify-content:center;padding:4px 7px"
            title="Close"
            @click="reviseModal.open = false"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
              <line x1="18" y1="6" x2="6" y2="18" />
              <line x1="6" y1="6" x2="18" y2="18" />
            </svg>
          </button>
        </div>

        <div style="display:grid;grid-template-columns:2fr 1fr;gap:10px">
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">Employee / Intern Name</label>
            <div
              v-if="reviseModal.isLocked"
              style="padding:7px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#f8fafc;font-weight:700;color:#0f172a;font-size:13px"
            >
              {{ reviseModal.staffName }} ({{ reviseModal.department }})
            </div>
            <select v-else v-model="reviseModal.logId" @change="onModalStaffOrDayChange" class="input">
              <option v-for="s in attendLogs" :key="s.id" :value="s.id">
                {{ s.staff_name }} ({{ s.department }})
              </option>
            </select>
          </div>
          <div>
            <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">Day</label>
            <div
              v-if="reviseModal.isLocked"
              style="padding:7px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#f8fafc;font-weight:700;color:#0f172a;font-size:13px"
            >
              Day {{ reviseModal.day }}
            </div>
            <select v-else v-model="reviseModal.day" @change="onModalStaffOrDayChange" class="input">
              <option v-for="n in 31" :key="n" :value="n">Day {{ n }}</option>
            </select>
          </div>
        </div>

        <div
          v-if="reviseModal.rawTimes.length > 0"
          style="background:#f8fafc;border:1px solid #e2e8f0;padding:8px 12px;border-radius:8px;font-size:12px"
        >
          <strong style="color:#334155">Raw Device Logs ({{ reviseModal.rawTimes.length }} scans):</strong>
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
            Duty Location / Shift Code / Status
          </label>
          <select v-model="reviseModal.status" class="input">
            <option value="">Auto (Detect from Clock-In &amp; Out)</option>
            <optgroup label="Duty Location &amp; Remote">
              <option value="WFA">WFA — Work From Anywhere</option>
              <option value="WFH">WFH — Work From Home</option>
              <option value="ClientSite">ClientSite — Client Site</option>
              <option value="HQ Office">HQ Office — Headquarters</option>
              <option value="BPH Site">BPH Site — BPH Site</option>
              <option value="SPRM Site">SPRM Site — SPRM Site</option>
              <option value="JPS Office">JPS Office — JPS Office</option>
            </optgroup>
            <optgroup label="JPS Shift &amp; OT Roster">
              <option value="OT">OT — Overtime / Off Day Replacement (100% OT)</option>
              <option value="A (0900-2100)">A — 12H Day Shift (09:00 - 21:00)</option>
              <option value="B (2100-0900)">B — 12H Night Shift (21:00 - 09:00)</option>
              <option value="BA">BA — Backup Shift A (12H)</option>
              <option value="BB">BB — Backup Shift B (12H)</option>
              <option value="N (0900-1800)">N — Normal Hours (09:00 - 18:00)</option>
            </optgroup>
            <optgroup label="Leave, Off Day &amp; Absence">
              <option value="C">C — Off Day</option>
              <option value="AL">AL — Annual Leave</option>
              <option value="EL">EL — Emergency Leave</option>
              <option value="MC">MC — Medical Leave</option>
              <option value="MIA">MIA — Missing In Action (Absent Without Notice)</option>
            </optgroup>
          </select>
        </div>

        <div>
          <label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;color:#334155">
            HR Revision Remark
          </label>
          <input
            v-model="reviseModal.remark"
            type="text"
            class="input"
            placeholder="e.g., Workshop / Assigned to BPH Site / WFA"
          />
        </div>

        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px">
          <button class="btn" @click="reviseModal.open = false">Cancel</button>
          <button class="btn btn-primary" :disabled="savingRevise" @click="saveRevision">
            {{ savingRevise ? 'Saving...' : 'Save Manual Revision' }}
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
const sortBy = ref('name_asc');
const searchQuery = ref('');
const statusMessage = ref('');
const statusError = ref(false);

const SAVED_ALIAS_STORAGE_KEY = 'hr_attendance_name_aliases_v1';

const getSavedAliases = () => {
  try {
    return JSON.parse(localStorage.getItem(SAVED_ALIAS_STORAGE_KEY) || '{}');
  } catch {
    return {};
  }
};

const saveAliasesToMemory = (newMap) => {
  try {
    const existing = getSavedAliases();
    localStorage.setItem(SAVED_ALIAS_STORAGE_KEY, JSON.stringify({ ...existing, ...newMap }));
  } catch {
    // Ignore if localStorage is blocked
  }
};

const importModal = ref({
  open: false,
  step: 1,
  customLabel: '',
  files: [],
  isDragging: false,
  previewing: false,
  searchFilter: '',
  withLogsOnly: false,
  humanizeEntries: [],
  error: '',
});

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
  isLocked: false,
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
    statusMessage.value = 'Failed to load attendance data from server.';
  } finally {
    loading.value = false;
  }
};

/* MULTI-FILE IMPORT & MERGE MODAL */
const openImportModal = () => {
  importModal.value = {
    open: true,
    step: 1,
    customLabel: '',
    files: [],
    isDragging: false,
    previewing: false,
    searchFilter: '',
    withLogsOnly: false,
    humanizeEntries: [],
    error: '',
  };
};

const closeImportModal = () => {
  if (uploading.value || importModal.value.previewing) return;
  importModal.value.open = false;
};

const appendFilesToModal = (newFilesList) => {
  importModal.value.error = '';
  const validExt = ['xls', 'xlsx', 'csv'];
  Array.from(newFilesList || []).forEach((file) => {
    const ext = file.name.split('.').pop().toLowerCase();
    if (!validExt.includes(ext)) return;
    const exists = importModal.value.files.some((f) => f.name === file.name && f.size === file.size);
    if (!exists) {
      importModal.value.files.push(file);
    }
  });

  if (!importModal.value.customLabel && importModal.value.files.length > 0) {
    const first = importModal.value.files[0].name.replace(/\.[^/.]+$/, '');
    importModal.value.customLabel = importModal.value.files.length > 1
      ? `${first} (+${importModal.value.files.length - 1} files)`
      : first;
  }
};

const onModalFilesSelected = (event) => {
  appendFilesToModal(event.target.files);
  event.target.value = '';
};

const onModalFilesDropped = (event) => {
  importModal.value.isDragging = false;
  appendFilesToModal(event.dataTransfer?.files);
};

const removeModalFile = (index) => {
  importModal.value.files.splice(index, 1);
};

const formatFileSize = (bytes) => {
  if (!bytes || bytes <= 0) return '0 KB';
  if (bytes < 1024 * 1024) {
    return (bytes / 1024).toFixed(1) + ' KB';
  }
  return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
};

const filteredHumanizeEntries = computed(() => {
  const q = (importModal.value.searchFilter || '').trim().toLowerCase();
  return importModal.value.humanizeEntries.filter((e) => {
    if (importModal.value.withLogsOnly && (e.active_days || 0) <= 0) {
      return false;
    }
    if (!q) return true;
    return (
      String(e.raw_name || '').toLowerCase().includes(q) ||
      String(e.target_name || '').toLowerCase().includes(q) ||
      (e.device_ids || []).some((id) => String(id).toLowerCase().includes(q))
    );
  });
});

const uniqueTargetNames = computed(() => {
  const set = new Set();
  importModal.value.humanizeEntries.forEach((e) => {
    const clean = (e.target_name || '').trim().toUpperCase();
    if (clean && !e.is_noise) set.add(clean);
  });
  return Array.from(set).sort();
});

const selectedHumanizeCount = computed(() =>
  importModal.value.humanizeEntries.filter((e) => e.include).length
);

const isAllFilteredSelected = computed(() => {
  if (filteredHumanizeEntries.value.length === 0) return false;
  return filteredHumanizeEntries.value.every((e) => e.include);
});

const hasAnyRegisteredStaff = computed(() =>
  importModal.value.humanizeEntries.some((e) => e.is_registered)
);

const toggleSelectAllFiltered = (checked) => {
  filteredHumanizeEntries.value.forEach((e) => {
    e.include = checked;
  });
};

const onWithLogsOnlyChange = () => {
  if (importModal.value.withLogsOnly) {
    importModal.value.humanizeEntries.forEach((e) => {
      e.include = !e.is_noise && (e.active_days || 0) > 0;
    });
  }
};

const selectOnlyRegistered = () => {
  importModal.value.humanizeEntries.forEach((e) => {
    e.include = Boolean(e.is_registered);
  });
};

const openNameEdit = (item) => {
  item.mergeSearch = '';
  item.is_editing = true;
};

const getFilteredMergeNames = (query) => {
  const q = (query || '').trim().toUpperCase();
  if (!q) return [];
  return uniqueTargetNames.value
    .filter((n) => n.includes(q))
    .slice(0, 8);
};

const selectMergeName = (item, selectedName) => {
  item.target_name = selectedName;
  item.mergeSearch = '';
  item.is_editing = false;
};

const applyFirstMatch = (item) => {
  const matches = getFilteredMergeNames(item.mergeSearch);
  if (matches.length > 0) {
    selectMergeName(item, matches[0]);
  }
};

const goToHumanizeStep = async () => {
  if (importModal.value.files.length === 0) return;
  importModal.value.previewing = true;
  importModal.value.error = '';

  const formData = new FormData();
  importModal.value.files.forEach((f) => formData.append('files[]', f));

  try {
    const res = await api.post('/attendances/preview', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    const entries = res.data.entries || [];
    const savedAliases = getSavedAliases();

    importModal.value.humanizeEntries = entries.map((e) => {
      const rememberedTarget = savedAliases[e.raw_key];
      return {
        ...e,
        target_name: rememberedTarget || e.target_name,
        include: e.is_noise ? false : true,
        is_editing: false,
        mergeSearch: '',
      };
    });
    importModal.value.step = 2;
  } catch (err) {
    importModal.value.error = err.response?.data?.message || 'Failed to read Excel files for name review.';
  } finally {
    importModal.value.previewing = false;
  }
};

const submitFinalImport = async () => {
  uploading.value = true;
  importModal.value.error = '';
  statusMessage.value = '';
  statusError.value = false;

  const nameMap = {};
  const excludedKeys = [];
  importModal.value.humanizeEntries.forEach((item) => {
    if (!item.include) {
      excludedKeys.push(item.raw_key);
      return;
    }
    const cleanTarget = (item.target_name || item.raw_name || '').trim().toUpperCase();
    if (cleanTarget) {
      nameMap[item.raw_key] = cleanTarget;
    }
  });

  saveAliasesToMemory(nameMap);

  const formData = new FormData();
  importModal.value.files.forEach((f) => formData.append('files[]', f));
  formData.append('overwrite', overwriteSameMonth.value ? '1' : '0');
  formData.append('custom_label', importModal.value.customLabel.trim());
  formData.append('name_map', JSON.stringify(nameMap));
  formData.append('excluded_keys', JSON.stringify(excludedKeys));

  try {
    const res = await api.post('/attendances/import', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    statusMessage.value = res.data.message || 'Excel files successfully imported!';
    importModal.value.open = false;
    await fetchData(res.data.import_id);
  } catch (err) {
    importModal.value.error = err.response?.data?.message || 'Error while importing Excel files.';
  } finally {
    uploading.value = false;
  }
};

const updateStaffDepartment = async (staff, newDept) => {
  try {
    const res = await api.post(`/attendances/logs/${staff.id}/revise`, {
      department: newDept,
    });
    staff.department = res.data.department;
    statusError.value = false;
    statusMessage.value = `Department for ${staff.staff_name} updated to ${newDept}.`;
  } catch (err) {
    statusError.value = true;
    statusMessage.value = 'Failed to update employee department.';
  }
};

const focusStaffMatrix = (staff) => {
  searchQuery.value = staff.staff_name;
  viewMode.value = 'excel_matrix';
};

const openReviseModal = (staff, dayObj, locked = true) => {
  reviseModal.value = {
    open: true,
    isLocked: locked,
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
  openReviseModal(firstStaff, firstDay, false);
};

const onModalStaffOrDayChange = () => {
  const staff = attendLogs.value.find((s) => s.id === reviseModal.value.logId);
  if (!staff) return;
  const dayObj = (staff.days_data || []).find((d) => d.day === reviseModal.value.day);
  if (dayObj) {
    openReviseModal(staff, dayObj, false);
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
    statusMessage.value = `Manual revision for Day ${reviseModal.value.day} (${staff?.staff_name || ''}) saved.`;
    reviseModal.value.open = false;
  } catch (err) {
    statusError.value = true;
    statusMessage.value = err.response?.data?.message || 'Failed to save manual revision.';
  } finally {
    savingRevise.value = false;
  }
};

const deleteImport = async (id) => {
  if (!confirm('Delete this Excel import record from the database?')) return;
  try {
    await api.delete(`/attendances/${id}`);
    statusError.value = false;
    statusMessage.value = 'Import record deleted.';
    await fetchData();
  } catch (err) {
    statusError.value = true;
    statusMessage.value = 'Failed to delete record.';
  }
};

const filteredAttendLogs = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  const filtered = attendLogs.value.filter((s) => {
    const matchDept = selectedDept.value === 'ALL' || (s.department || 'IT') === selectedDept.value;
    const matchQuery =
      !q ||
      s.staff_name.toLowerCase().includes(q) ||
      String(s.device_user_id).toLowerCase().includes(q);
    return matchDept && matchQuery;
  });

  return [...filtered].sort((a, b) => {
    if (sortBy.value === 'name_asc') {
      return (a.staff_name || '').localeCompare(b.staff_name || '', 'en', { sensitivity: 'base' });
    }
    if (sortBy.value === 'name_desc') {
      return (b.staff_name || '').localeCompare(a.staff_name || '', 'en', { sensitivity: 'base' });
    }
    return Number(a.device_user_id || 0) - Number(b.device_user_id || 0);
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
    .map(([k, v]) => `${k}: ${v}d`)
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
  const parts = [`Day ${dayObj.day} (Click to edit)`];
  if (dayObj.shift) {
    parts.push(`Location/Status: ${dayObj.shift}`);
  }
  if (dayObj.times && dayObj.times.length > 0) {
    parts.push(`Device logs: ${dayObj.times.join(', ')}`);
  }
  if ((dayObj.ot_minutes || 0) > 0) {
    parts.push(`Daily OT: ${dayObj.ot_label}`);
  }
  if (dayObj.is_late) {
    parts.push(`Late ${dayObj.late_minutes} min`);
  }
  if (dayObj.remark) {
    parts.push(`HR Remark: ${dayObj.remark}`);
  }
  return parts.join(' | ');
};

onMounted(() => {
  fetchData();
});
</script>

<style scoped>
/* TABLE TABS BAR */
.table-tabs-bar {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  background: #f8fafc;
  border-bottom: 1px solid #cbd5e1;
  padding: 0 8px;
}

.table-tabs-list {
  display: flex;
  align-items: center;
  gap: 2px;
}

.table-tab-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 9px 14px;
  font-size: 12px;
  font-weight: 600;
  color: #64748b;
  background: transparent;
  border: none;
  border-bottom: 2.5px solid transparent;
  cursor: pointer;
  transition: color 0.15s ease, border-color 0.15s ease, background-color 0.15s ease;
}

.table-tab-btn:hover {
  color: #1e293b;
  background: rgba(226, 232, 240, 0.45);
}

.table-tab-btn.active {
  color: #1d4ed8;
  font-weight: 700;
  border-bottom-color: #2563eb;
  background: #ffffff;
}

/* COMPACT STATUS LEGEND (1 ROW) */
.color-legend-footer {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 7px 14px;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  font-size: 11px;
  color: #475569;
}

/* DROPZONE */
.dropzone-box {
  border: 2px dashed #93c5fd;
  border-radius: 10px;
  background: #f8fafc;
  padding: 20px 16px;
  text-align: center;
  cursor: pointer;
  transition: border-color 0.15s ease, background-color 0.15s ease;
}

.dropzone-box:hover,
.dropzone-box.dragging {
  border-color: #2563eb;
  background: #eff6ff;
}

/* MASTER SUMMARY TABLE */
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

/* COMPACT EXCEL MATRIX */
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