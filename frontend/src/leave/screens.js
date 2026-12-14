import { leaveColorLegendHtml } from './core.js';

export const screensHtml = `
<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
<symbol id="i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></symbol>
<symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
<symbol id="i-list" viewBox="0 0 24 24"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></symbol>
<symbol id="i-cal" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></symbol>
<symbol id="i-inbox" viewBox="0 0 24 24"><path d="M4 4h16v16H4zM4 13h4l2 3h4l2-3h4"/></symbol>
<symbol id="i-sliders" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/><circle cx="9" cy="6" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="8" cy="18" r="2"/></symbol>
<symbol id="i-flow" viewBox="0 0 24 24"><rect x="2" y="3" width="7" height="6" rx="1.5"/><rect x="15" y="15" width="7" height="6" rx="1.5"/><path d="M9 6h4a3 3 0 0 1 3 3v6"/></symbol>
<symbol id="i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></symbol>
<symbol id="i-ledger" viewBox="0 0 24 24"><path d="M6 3h12v18H6zM9 7h6M9 11h6M9 15h4"/></symbol>
<symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></symbol>
<symbol id="i-bell" viewBox="0 0 24 24"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></symbol>
<symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></symbol>
<symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></symbol>
<symbol id="i-x" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></symbol>
<symbol id="i-up" viewBox="0 0 24 24"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 20h16"/></symbol>
<symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
<symbol id="i-alert" viewBox="0 0 24 24"><path d="M12 3 2 20h20L12 3zM12 9v5M12 17h.01"/></symbol>
<symbol id="i-cl" viewBox="0 0 24 24"><path d="m15 18-6-6 6-6"/></symbol>
<symbol id="i-cr" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
<symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></symbol>
<symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></symbol>
<symbol id="i-down" viewBox="0 0 24 24"><path d="M12 3v12m0 0 4-4m-4 4-4-4M4 21h16"/></symbol>
<symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/></symbol>
<symbol id="i-shuffle" viewBox="0 0 24 24"><path d="M3 7h4l10 10h4M17 3l4 4-4 4M3 17h4l3-3M17 13l4 4-4 4"/></symbol>
<symbol id="i-logout" viewBox="0 0 24 24"><path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5M15 8l4 4-4 4M9 12h10"/></symbol>
<symbol id="i-moon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M15 4a7 7 0 1 0 5 12A7 7 0 0 1 15 4z"/></symbol>
</defs></svg>

<div class="app">
  <!-- ========== Sidebar ========== -->
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <img class="brand-logo" alt="2EN Apps Management logo" src="/logo.png">
      <div class="brand-txt"><strong>2EN APPS MANAGEMENT</strong><small>HR System · Malaysia</small></div>
    </div>
    <nav class="nav">
      <div class="nav-label">WORKSPACE</div>
      <button class="nav-item active" data-action="goto" data-screen="dashboard" data-roles="boss,hr_admin,manager,staff,intern"><svg class="ic"><use href="#i-grid"/></svg>Dashboard</button>
      <button class="nav-item" data-action="goto" data-screen="apply" data-roles="boss,hr_admin,manager,staff,intern"><svg class="ic"><use href="#i-plus"/></svg>Apply Leave</button>
      <button class="nav-item" data-action="goto" data-screen="requests" data-roles="boss,hr_admin,manager,staff,intern"><svg class="ic"><use href="#i-list"/></svg>My Requests</button>
      <button class="nav-item" data-action="goto" data-screen="calendar" data-roles="boss,hr_admin,manager,staff,intern"><svg class="ic"><use href="#i-cal"/></svg>Team Calendar</button>
      <div class="nav-label">APPROVALS</div>
      <button class="nav-item" data-action="goto" data-screen="inbox" data-roles="boss,hr_admin,manager"><svg class="ic"><use href="#i-inbox"/></svg>Approval Inbox <span class="nav-badge" id="navInboxCount">2</span></button>
      <div class="nav-label" data-roles="hr_admin">HR ADMIN</div>
      <button class="nav-item" data-action="goto" data-screen="leavetypes" data-roles="hr_admin"><svg class="ic"><use href="#i-sliders"/></svg>Leave Types &amp; Policy</button>
      <button class="nav-item" data-action="goto" data-screen="workflow" data-roles="hr_admin"><svg class="ic"><use href="#i-flow"/></svg>Approval Workflow</button>
      <button class="nav-item" data-action="goto" data-screen="holidays" data-roles="hr_admin"><svg class="ic"><use href="#i-globe"/></svg>Holiday Calendar</button>
      <button class="nav-item" data-action="goto" data-screen="ledger" data-roles="hr_admin"><svg class="ic"><use href="#i-ledger"/></svg>Balance Ledger</button>
      <button class="nav-item" data-action="goto" data-screen="reports" data-roles="hr_admin,boss"><svg class="ic"><use href="#i-chart"/></svg>Reports</button>
      <div class="nav-label" data-roles="hr_admin">COMPLIANCE</div>
      <button class="nav-item" data-action="goto" data-screen="audit" data-roles="hr_admin,boss"><svg class="ic"><use href="#i-ledger"/></svg>Audit Trail <span class="tag no" style="margin-left:auto;font-size:9px">READ ONLY</span></button>
    </nav>
  </aside>

  <!-- ========== Main ========== -->
  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-btn" data-action="toggle-menu" aria-label="Menu"><svg class="ic"><use href="#i-menu"/></svg></button>
      <h2 id="topTitle">Dashboard</h2>
      <div class="spacer"></div>
      <button class="icon-btn" data-action="notif" aria-label="Notifications"><svg class="ic"><use href="#i-bell"/></svg><i class="red-dot"></i></button>
      <button class="icon-btn" data-action="toggle-dark" aria-label="Toggle dark mode" title="Toggle dark mode"><svg class="ic"><use href="#i-moon"/></svg></button>
      <div class="user-box">
        <div class="user-meta">
          <b id="topName"></b>
          <span><span class="pill soft-accent" id="topDept"></span> <span id="topRole"></span></span>
        </div>
        <div class="avatar" id="avatar">--</div>
        <button class="icon-btn" data-action="logout" aria-label="Sign out" title="Sign out"><svg class="ic"><use href="#i-logout"/></svg></button>
      </div>
    </header>

    <main class="content">
      <!-- ---------- Dashboard ---------- -->
      <section class="screen active" id="scr-dashboard">
        <div class="page-head">
          <div><h1 id="dashTitle">Leave overview</h1><p id="dashSub">Here is your leave overview for 2026.</p></div>

          <button class="btn primary" data-action="goto" data-screen="apply" data-roles="boss,hr_admin,manager,staff,intern"><svg class="ic sm"><use href="#i-plus"/></svg>Apply Leave</button>
        </div>
        <div class="grid g4" id="balanceCards"></div>
        <div class="grid g3 mt16" id="dashStats"></div>
        <div class="grid g2 mt16">
          <div class="card">
            <div class="card-head"><h3>Recent requests</h3><span class="link" data-action="goto" data-screen="requests">View all →</span></div>
            <div id="dashRecent"></div>
          </div>
          <div id="dashSide"></div>
        </div>
      </section>

      <!-- ---------- Apply Leave ---------- -->
      <section class="screen" id="scr-apply">
        <div class="page-head">
          <div><h1>Apply Leave</h1><p>UC-01 · Policy checks run live as you fill the form.</p></div>
          <span class="pill soft-accent"><svg class="ic sm"><use href="#i-info"/></svg> Act 265 compliant</span>
        </div>
        <div class="grid apply-layout">
          <div class="card">
            <div class="card-head"><h3>1 · Leave details</h3><span class="tiny muted">* Required</span></div>
            <div class="lbl" style="margin-bottom:8px">Leave type *</div>
            <div class="type-grid" id="typeGrid"></div>
            <div class="sub-legend"><svg class="ic sm"><use href="#i-info"/></svg><span>Some leave types require a <b>substitute</b> to be assigned before approval.</span></div>
            <div class="field">
              <label for="applyApprover">Approving Manager *</label>
              <select id="applyApprover"><option value="">— Select approving manager —</option></select>
              <div class="hint" id="approverHint">Required — this manager reviews your request first.</div>
            </div>
            <div class="field-row">
              <div class="field">
                <label>Start date *</label>
                <div class="dp-wrap"><input type="text" id="applyStart" class="dp-input" placeholder="Select start date" readonly autocomplete="off"></div>

                <div class="hint">Any date can be selected, including weekends. Public holidays are disabled.</div>
              </div>
              <div class="field">
                <label>End date *</label>
                <div class="dp-wrap"><input type="text" id="applyEnd" class="dp-input" placeholder="Select end date" readonly autocomplete="off"></div>

                <div class="hint">Any date can be selected, including weekends. Public holidays are disabled.</div>
              </div>
            </div>
            <div class="field">
              <label class="lbl" for="applySession">Session</label>
              <select class="session-select" id="applySession">
                <option value="FULL">Full day (1 day)</option>
                <option value="AM">Morning only (0.5 day)</option>
                <option value="PM">Afternoon only (0.5 day)</option>
              </select>
              <div class="hint">Half-day sessions deduct 0.5 day on the first and last working day.</div>
            </div>
            <div class="field">
              <label>Reason *</label>
              <textarea id="applyReason" maxlength="500" placeholder="Briefly describe the purpose of your leave…"></textarea>
              <div class="hint"><span id="charCount">0</span>/500 characters</div>
            </div>
            <div class="field-row">
              <div class="field">
                <label id="handoverLabel">Handover colleague</label>
                <select id="applyHandover"><option value="">— Select (optional) —</option></select>
                <div class="hint" id="handoverHint"></div>
              </div>
              <div class="field">
                <label>Supporting document</label>
                <div class="file-drop" data-action="pick-file">
                  <input type="file" id="applyFile" style="display:none">
                  <svg class="ic"><use href="#i-up"/></svg>
                  <div id="fileLabel">Click to upload <b>MC / supporting file</b></div>
                </div>
                <div class="hint" id="fileHint">Required for Medical Leave (MC) above 3 days.</div>
              </div>
            </div>
            <div id="applyErrors"></div>
            <div class="form-actions">
              <button class="btn ghost" data-action="save-draft">Save as draft</button>
              <button class="btn primary" data-action="submit-leave"><svg class="ic sm"><use href="#i-check"/></svg>Submit application</button>
            </div>
          </div>
          <div>
            <div class="card" id="applySummary"></div>
            <div class="card mt16" id="policyCard"></div>
          </div>
        </div>
      </section>

      <!-- ---------- My Requests ---------- -->
      <section class="screen" id="scr-requests">
        <div class="page-head">
          <div><h1>My Requests</h1><p>UC-02 · New and past requests with full approval history.</p></div>
          <button class="btn primary" data-action="goto" data-screen="apply" data-roles="boss,hr_admin,manager,staff,intern"><svg class="ic sm"><use href="#i-plus"/></svg>New request</button>
        </div>
        <div class="tabs" id="reqTabs">
          <button class="tab on" data-action="req-tab" data-tab="new">New requests <span class="tab-count" id="newReqCount">0</span></button>
          <button class="tab" data-action="req-tab" data-tab="past">Past requests <span class="tab-count" id="pastReqCount">0</span></button>
        </div>
        <div class="card">
          <div class="toolbar">
            <select id="reqFilter" data-action="req-filter">
              <option value="all">All statuses</option><option value="PENDING">Pending</option>
              <option value="APPROVED">Approved</option><option value="REJECTED">Rejected</option>
              <option value="CANCELLED">Cancelled</option><option value="DRAFT">Draft</option>
            </select>
            <input id="reqSearch" type="search" placeholder="Search ID / type…" data-action="req-search">
            <div class="spacer"></div>
            <span class="tiny muted" id="reqCount"></span>
          </div>
          <div class="table-wrap"><table>
            <thead><tr><th>Reference</th><th>Leave type</th><th>Period</th><th>Days</th><th>Submitted</th><th>Status</th><th></th></tr></thead>
            <tbody id="requestsBody"></tbody>
          </table></div>
        </div>
      </section>

      <!-- ---------- Approval Inbox ---------- -->
      <section class="screen" id="scr-inbox">
        <div class="page-head">
          <div><h1>Approval Inbox</h1><p>UC-04 / UC-05 · Review, approve, reject or delegate.</p></div>
          <div style="display:flex;gap:8px">
            <button class="btn ghost" data-action="delegate"><svg class="ic sm"><use href="#i-shuffle"/></svg>Delegate</button>
            <button class="btn approve" data-action="bulk-approve"><svg class="ic sm"><use href="#i-check"/></svg>Approve selected</button>
          </div>
        </div>
        <div class="toolbar">
          <select id="inboxFilter" data-action="inbox-filter"><option value="pending">Awaiting my action</option><option value="all">All in my queue</option></select>
          <span class="tiny muted" id="inboxCountText"></span>
        </div>
        <div id="inboxList" class="grid" style="gap:12px"></div>
      </section>

      <!-- ---------- Team Calendar ---------- -->
      <section class="screen" id="scr-calendar">
        <div class="page-head">
          <div><h1>Team Calendar</h1><p>UC-03 · Only approved leave is shown, after final acceptance.</p></div>
          <button class="btn primary" data-action="goto" data-screen="apply" data-roles="boss,hr_admin,manager,staff,intern"><svg class="ic sm"><use href="#i-plus"/></svg>Apply Leave</button>
        </div>
        <div class="calendar-stack">
          <div class="card">
            <div class="card-head"><h3>Leave information</h3><span class="tiny muted" id="calInfoMonth">November 2026</span></div>
            <div class="side-list cal-leave-list" id="calLeaveList"></div>
          </div>
          <div class="calendar-layout">
            <div class="card">
              <div class="toolbar">
                <button class="icon-btn" data-action="cal-prev"><svg class="ic"><use href="#i-cl"/></svg></button>
                <h3 id="calTitle" style="min-width:160px;text-align:center">November 2026</h3>
                <button class="icon-btn" data-action="cal-next"><svg class="ic"><use href="#i-cr"/></svg></button>
                <div class="spacer"></div>
                <select id="calDept" data-action="cal-filter" style="width:auto"><option value="all">All departments</option></select>
                <button class="btn ghost sm" data-action="cal-today">Today</button>
              </div>
              <div class="leave-color-legend">
                <b>Leave type colors</b>
                <div class="legend-row">${leaveColorLegendHtml()}</div>
              </div>
              <div class="legend-row">
                <span><i style="background:var(--yellow-soft);border:1px solid #EAB308"></i>Public holiday</span>
                <span><i style="background:var(--primary)"></i>Today</span>
              </div>
              <div class="cal-head"><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div><div>Sun</div></div>
              <div class="cal-grid" id="calGrid"></div>
            </div>
            <aside class="card calendar-side">
              <div class="card-head"><h3>Public holidays</h3></div>
              <div class="side-list" id="calHolidayList"></div>
            </aside>
          </div>
        </div>
      </section>
      <!-- ---------- Leave Types & Policy ---------- -->
      <section class="screen" id="scr-leavetypes">
        <div class="page-head">
          <div><h1>Leave Types &amp; Policy</h1><p>UC-07 · Entitlement, accrual, carry-forward and notice settings.</p></div>
          <button class="btn primary" data-action="add-leavetype"><svg class="ic sm"><use href="#i-plus"/></svg>New leave type</button>
        </div>
        <div class="notice warn" style="margin-bottom:16px"><svg class="ic"><use href="#i-alert"/></svg><div><b>Carry-forward rule:</b> maximum <b>2 days</b> may be carried from the previous year. They can only be used by leave starting from <b>1 January to 31 March</b>; any unused days are gone after 31 March.</div></div>
        <div class="card">
          <div class="card-head"><h3>Statutory entitlement grid <span class="tag statutory">Act 265</span></h3><span class="tiny muted">Engine applies max(company, statutory)</span></div>
          <div class="table-wrap"><table>
            <thead><tr><th>Leave type</th><th>&lt; 2 years</th><th>2 – 5 years</th><th>&gt; 5 years</th><th>Notes</th></tr></thead>
            <tbody>
              <tr><td><b>Annual Leave</b></td><td>8 days</td><td>12 days</td><td>16 days</td><td class="muted">Accrues monthly; pro-rated on exit</td></tr>
              <tr><td><b>Medical (MC)</b></td><td>14 days</td><td>18 days</td><td>22 days</td><td class="muted">+ 60 days hospitalisation</td></tr>
              <tr><td><b>Maternity</b></td><td colspan="3" style="text-align:center">98 consecutive days</td><td class="muted">Employed ≥ 90 days</td></tr>
              <tr><td><b>Paternity</b></td><td colspan="3" style="text-align:center">7 consecutive days</td><td class="muted">Married, 5 births cap</td></tr>
              <tr><td><b>Public Holidays</b></td><td colspan="3" style="text-align:center">11 paid days (5 employer-chosen)</td><td class="muted">Federal + state calendars</td></tr>
            </tbody>
          </table></div>
        </div>
        <div class="card mt16">
          <div class="card-head"><h3>Configured leave types</h3><span class="tiny muted" id="ltCount"></span></div>
          <div class="table-wrap"><table>
            <thead><tr><th>Code</th><th>Name</th><th>Entitlement</th><th>Accrual</th><th>Carry forward</th><th>Notice</th><th>Flags</th><th>Active</th><th></th></tr></thead>
            <tbody id="leaveTypesBody"></tbody>
          </table></div>
        </div>
      </section>

      <!-- ---------- Workflow Builder ---------- -->
      <section class="screen" id="scr-workflow">
        <div class="page-head">
          <div><h1>Approval Workflow</h1><p>UC-08 · Sequential or same-level (any-one) approval, with scopes.</p></div>
          <button class="btn primary" data-action="save-workflow"><svg class="ic sm"><use href="#i-check"/></svg>Save workflow</button>
        </div>
        <div class="card" style="margin-bottom:16px">
          <div class="card-head">
            <div class="org-head-left">
              <h3>Organisation hierarchy</h3>
              <div class="org-dept-bar">
                <span class="org-depts-label">Departments</span>
                <span class="org-dept">HR</span>
                <span class="org-dept">DEV</span>
                <span class="org-dept">QA</span>
                <span class="org-dept">BA</span>
                <span class="org-dept">PROJECT</span>
              </div>
            </div>
            <span class="pill soft-accent">Approval authority</span>
          </div>
          <div class="hierarchy">
            <div class="hier-node"><span>STAFF / INTERN</span><b>Reports to department manager; intern requires a substitute</b></div>
            <div class="hier-arrow">→</div>
            <div class="hier-node"><span>DEPARTMENT MANAGER</span><b>One per department · approves staff, intern &amp; HR admin</b></div>
            <div class="hier-arrow">→</div>
            <div class="hier-node"><span>HR ADMIN</span><b>Final check for staff/intern leave &amp; approves boss leave</b></div>
            <div class="hier-arrow">→</div>
            <div class="hier-node"><span>BOSS / OWNER</span><b>Approves department managers only</b></div>
          </div>
          <div class="notice mt16"><svg class="ic"><use href="#i-info"/></svg><div><b>Staff / intern:</b> substitute → department manager → HR admin (no boss step, even for long leave). <b>Department manager:</b> boss only. <b>HR admin:</b> own department manager only. <b>Boss:</b> HR admin only.</div></div>
        </div>
        <div class="grid g2">
          <div class="card">
            <div class="card-head"><h3>Workflow: Standard Leave</h3><span class="pill">Default</span></div>
            <div class="field">
              <label>Approval mode</label>
              <div class="field-row" style="grid-template-columns:1fr 1fr">
                <button class="btn ghost" id="modeSeq" data-action="wf-mode" data-mode="sequential" style="justify-content:flex-start">Sequential (multi-level)</button>
                <button class="btn ghost" id="modePar" data-action="wf-mode" data-mode="parallel" style="justify-content:flex-start">Same level (any one)</button>
              </div>
              <div class="hint" id="modeHint"></div>
            </div>
            <div class="lbl" style="margin:16px 0 8px">Steps</div>
            <div class="seq" id="wfSteps"></div>
            <button class="btn ghost sm" data-action="wf-add"><svg class="ic sm"><use href="#i-plus"/></svg>Add step</button>
            <div class="notice mt16"><svg class="ic"><use href="#i-info"/></svg><div>Leave types that require a <b>substitute</b> must have cover assigned first, then approval from the <b>manager</b> and <b>HR admin</b>.</div></div>
          </div>
          <div class="card">
            <div class="card-head"><h3>Scope rules</h3><button class="btn ghost sm" data-action="scope-add"><svg class="ic sm"><use href="#i-plus"/></svg>Add scope</button></div>
            <div id="wfScopes"></div>
            <div class="card-head" style="margin-top:20px"><h3>Runtime settings</h3></div>
            <div class="sum-line"><span>Approval SLA</span><b class="b">2 working days</b></div>
            <div class="sum-line"><span>Reminder / escalation</span><b class="b">1 day / 3 days</b></div>
            <div class="sum-line"><span>Delegation</span><b class="b">Allowed</b></div>
            <div class="sum-line"><span>Fallback if no approver</span><b class="b">HR Admin</b></div>
            <div class="sum-line"><span>Payroll cut-off</span><b class="b">25th of month</b></div>
          </div>
        </div>
      </section>

      <!-- ---------- Holiday Calendar ---------- -->
      <section class="screen" id="scr-holidays">
        <div class="page-head">
          <div><h1>Holiday Calendar</h1><p>UC-09 · Federal, state and company holidays. Working days drive day-counting.</p></div>
          <button class="btn primary" data-action="add-holiday"><svg class="ic sm"><use href="#i-plus"/></svg>Add holiday</button>
        </div>
        <div class="notice warn" style="margin-bottom:16px"><svg class="ic"><use href="#i-alert"/></svg><div><b>11 paid public holidays</b> per year — 5 chosen by the employer. State calendars differ; a PH inside an AL range is <b>not</b> deducted. A PH worked creates <b>Replacement Leave</b> 1:1. Adding a new holiday here disables the date in every leave picker and sends a notification to all other staff.</div></div>
        <div class="card">
          <div class="toolbar">
            <select id="holYear" data-action="hol-filter" style="width:auto"><option>2026</option><option>2027</option></select>
            <select id="holState" data-action="hol-filter" style="width:auto"><option value="all">All states</option><option value="SEL">Selangor</option><option value="WLY">Kuala Lumpur</option><option value="JHR">Johor</option></select>
            <div class="spacer"></div><span class="tiny muted" id="holCount"></span>
          </div>
          <div class="table-wrap"><table>
            <thead><tr><th>Date</th><th>Holiday</th><th>Source</th><th>State</th><th>Replacement</th><th></th></tr></thead>
            <tbody id="holidaysBody"></tbody>
          </table></div>
        </div>
      </section>

      <!-- ---------- Balance Ledger ---------- -->
      <section class="screen" id="scr-ledger">
        <div class="page-head">
          <div><h1>Balance Ledger</h1><p>UC-10 / UC-11 · Append-only transactions; every change has a reason.</p></div>
          <button class="btn primary" data-action="adjust"><svg class="ic sm"><use href="#i-plus"/></svg>Adjust balance</button>
        </div>
        <div class="card">
          <div class="toolbar">
            <label class="tiny b" for="ledgerEmp">Employee</label>
            <div class="emp-combo">
              <input id="ledgerEmp" type="text" class="emp-combo-input" placeholder="Search employee by name…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ledgerEmpList" aria-autocomplete="list" data-action="ledger-q">
              <button type="button" class="emp-combo-clear" data-action="ledger-clear" aria-label="Clear employee search" title="Clear">×</button>
              <div class="emp-combo-list" id="ledgerEmpList" role="listbox" hidden></div>
            </div>
            <div class="spacer"></div><span class="pill"><svg class="ic sm"><use href="#i-ledger"/></svg>Immutable ledger</span>
          </div>
          <div class="grid g4" id="ledgerBalances"></div>
        </div>
        <div class="card mt16" id="carryCard"></div>
        <div class="card mt16">
          <div class="card-head"><h3>Transactions</h3><span class="tiny muted" id="ledgerCount"></span></div>
          <div class="table-wrap"><table>
            <thead><tr><th>Date</th><th>Type</th><th>Leave</th><th>Qty</th><th>Balance after</th><th>Reference</th><th>Reason</th></tr></thead>
            <tbody id="ledgerBody"></tbody>
          </table></div>
        </div>
      </section>

      <!-- ---------- Reports ---------- -->
      <section class="screen" id="scr-reports">
        <div class="page-head">
          <div><h1>Leave Reports</h1><p>UC-12 / UC-13 · Utilisation, liability and payroll-ready export.</p></div>
          <div style="display:flex;gap:8px">
            <button class="btn ghost" data-action="payroll-export"><svg class="ic sm"><use href="#i-ledger"/></svg>Payroll cut-off export</button>
            <button class="btn primary" data-action="export"><svg class="ic sm"><use href="#i-down"/></svg>Export CSV</button>
          </div>
        </div>
        <div class="toolbar">
          <select id="repYear" data-action="rep-filter" style="width:auto"><option>2026</option><option>2025</option></select>
          <select id="repDept" data-action="rep-filter" style="width:auto"><option value="all">All departments</option></select>
        </div>
        <div id="repPayroll"></div>
        <div class="grid g4" id="repKpis"></div>
        <div class="grid g2 mt16">
          <div class="card"><div class="card-head"><h3>Days taken by leave type</h3></div><div class="chart" id="repChart"></div></div>
          <div class="card"><div class="card-head"><h3>Leave liability (unused days)</h3><span class="pill soft-accent">Payroll input</span></div><div id="repLiability"></div></div>
        </div>
        <div class="card mt16"><div class="card-head"><h3>Request summary</h3></div><div class="table-wrap"><table><thead><tr><th>Type</th><th>Requests</th><th>Days</th><th>Approved</th><th>Pending</th></tr></thead><tbody id="repBody"></tbody></table></div></div>
      </section>

      <!-- ---------- Audit Trail ---------- -->
      <section class="screen" id="scr-audit">
        <div class="page-head">
          <div><h1>Audit Trail</h1><p>PDPA / compliance · immutable record of all writes and configuration changes.</p></div>
          <span class="pill"><svg class="ic sm"><use href="#i-ledger"/></svg>Read only</span>
        </div>
        <div class="notice" style="margin-bottom:16px"><svg class="ic"><use href="#i-info"/></svg><div>Records are append-only. Leave balances can only change through <b>leave_balance_transactions</b>; medical attachments are encrypted and access is logged.</div></div>
        <div class="card">
          <div class="toolbar">
            <select id="auditFilter" data-action="audit-filter" style="width:auto"><option value="all">All actions</option><option value="LEAVE">Leave lifecycle</option><option value="POLICY">Policy / config</option><option value="ACCESS">Access / delegation</option><option value="EXPORT">Export</option></select>
            <div class="spacer"></div><span class="tiny muted" id="auditCount"></span>
          </div>
          <div class="table-wrap"><table>
            <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Category</th><th>Entity</th><th>Detail</th><th>IP</th></tr></thead>
            <tbody id="auditBody"></tbody>
          </table></div>
        </div>
      </section>
    </main>
  </div>
</div>

<div id="modalRoot"></div>
<div id="toastRoot"></div>

`;
