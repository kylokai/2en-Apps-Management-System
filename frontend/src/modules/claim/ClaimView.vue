<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import api from '../../services/api';

const props = defineProps({
  currentUser: { type: Object, required: true },
  openClaimId: { type: [Number, String], default: null }
});
const emit = defineEmits(['notify', 'clear-open-claim', 'refresh-notifs']);

const API_BASE = 'http://localhost:8000';
const today = () => new Date().toISOString().slice(0, 10);

const roleCode = computed(() => props.currentUser?.role_code || 'STAFF');
const employee = computed(() => props.currentUser?.employee || {});
const isHR = computed(() => ['HR_ADMIN', 'HR_MANAGER', 'OWNER_BOSS'].includes(roleCode.value));
const isManager = computed(() => ['MANAGER', 'LINE_MANAGER'].includes(roleCode.value));

const viewMode = ref('list'); // 'list' | 'form' | 'detail'
const loading = ref(false);
const claims = ref([]);
const projectSummary = ref([]);
const selectedDetail = ref(null);
const activeReceiptIdx = ref(0);
const profileBank = ref(null);
const editing = ref(null);

/* Tab & filter state */
const hrViewTab = ref('company'); // 'company' | 'my'
const managerTab = ref('pending'); // 'pending' | 'history' | 'my'
const hrTypeFilter = ref('ALL');
const hrStatusFilter = ref('ALL');
const projectFilter = ref('');
const searchQuery = ref('');
const staffSearch = ref('');
const staffStatusFilter = ref('ALL');
const managerSearch = ref('');
const managerStatusFilter = ref('ALL');
const summaryMonth = ref(new Date().toISOString().slice(0, 7));
const notifications = ref([]);
const showNotif = ref(false);

const expenseCategories = [
  { value: 'PETROL', label: 'Petrol' },
  { value: 'TOLL', label: 'Toll' },
  { value: 'PARKING', label: 'Parking' },
  { value: 'ACCOMMODATION', label: 'Accommodation' },
  { value: 'FNB', label: 'Food & Beverages' },
  { value: 'MEDICAL', label: 'Medical Benefit' },
  { value: 'PANTRY', label: 'Pantry Supplies' }
];

const projectOptions = ['PKN', 'SPRM', 'JPS', 'DREAMS', 'HQ'];
const bankOptions = ['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Bank Islam', 'Hong Leong Bank', 'AmBank'];

let nextUid = 1;
function newItem(date) {
  return {
    uid: nextUid++,
    item_date: date || today(),
    expense_category: '',
    description: '',
    receipt_no: '',
    ocr_amount: null,
    payee_name: '',
    medical_store_name: '',
    distance_km: '',
    amount: '',
    receipt: null,
    existing_receipt_path: null,
    memo: null,
    existing_memo_path: null
  };
}

function blankForm() {
  return {
    claim_date: today(),
    claim_type: 'PETTY_CASH',
    project_name: '',
    pantry_site: 'HQ',
    payment_bank_name: '',
    payment_account_no: '',
    advancement_amount: 0,
    items: []
  };
}

const form = ref(blankForm());
const pantryQuota = ref({ has_limit: false });

const actionModal = ref({
  open: false,
  type: '',
  claim: null,
  remarks: '',
  approved_amount: 0,
  paid_amount: 0,
  payment_date: today(),
  payment_reference: '',
  payment_slip: null
});

/* Formatting helpers */
function formatDate(val) {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return String(val).slice(0, 10);
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

function money(v) {
  return (parseFloat(v) || 0).toFixed(2);
}

function pluralClaim(n) {
  return `${n} ${n === 1 ? 'claim' : 'claims'}`;
}

function maskAccountNo(num) {
  if (!num) return '-';
  const clean = String(num).replace(/\s+/g, '');
  if (clean.length <= 4) return clean;
  return '•••• ' + clean.slice(-4);
}

const designation = computed(() =>
  employee.value.position?.title || employee.value.position_title || props.currentUser?.role_name || '-'
);
const department = computed(() =>
  employee.value.department?.name || employee.value.department_name || '-'
);

function formatBankName(val) {
  if (!val || val === '-') return '-';
  const code = String(val).trim().toUpperCase();
  const map = {
    MBB: 'Maybank',
    MAYBANK: 'Maybank',
    CIMB: 'CIMB Bank',
    PBB: 'Public Bank',
    PUBLIC: 'Public Bank',
    RHB: 'RHB Bank',
    BIMB: 'Bank Islam',
    HLB: 'Hong Leong Bank',
    AMBANK: 'AmBank',
    BSN: 'Bank Simpanan Nasional (BSN)',
    BKR: 'Bank Rakyat'
  };
  return map[code] || val;
}

const bankName = computed(() =>
  formatBankName(profileBank.value?.bank_name || employee.value.bank_name)
);

const bankAccountNo = computed(() =>
  profileBank.value?.account_number || employee.value.account_number || ''
);
const exportUrl = computed(() => `${API_BASE}/api/claims/export`);

const dashTitle = computed(() => {
  if (isHR.value) return hrViewTab.value === 'my' ? 'My Claims' : 'Company Claims Master';
  if (isManager.value) return 'Manager Dashboard';
  return 'My Dashboard';
});
const dashSubtitle = computed(() => {
  if (isHR.value) {
    return hrViewTab.value === 'my'
      ? 'Track your personal claims from submission to payment'
      : '';
  }
  if (isManager.value) return 'Review team claims and manage your personal claims';
  return 'Track your claims from submission to payment.';
});

const itemModal = ref({
  open: false,
  editIdx: -1,
  dragging: false,
  data: newItem()
});

const hasPantryItem = computed(() =>
  form.value.items.some(i => i.expense_category === 'PANTRY') ||
  (itemModal.value.open && itemModal.value.data.expense_category === 'PANTRY')
);

const modalPantryTotal = computed(() => {
  const existingWithoutCurrent = form.value.items.reduce((sum, item, idx) => {
    if (idx === itemModal.value.editIdx) return sum;
    return item.expense_category === 'PANTRY' ? sum + (parseFloat(item.amount) || 0) : sum;
  }, 0);
  const currentModalAmt =
    itemModal.value.open && itemModal.value.data.expense_category === 'PANTRY'
      ? (parseFloat(itemModal.value.data.amount) || 0)
      : 0;
  return existingWithoutCurrent + currentModalAmt;
});
const isModalOverQuota = computed(() =>
  itemModal.value.data.expense_category === 'PANTRY' &&
  pantryQuota.value.has_limit &&
  modalPantryTotal.value > Number(pantryQuota.value.remaining_balance)
);
const modalOverQuotaDiff = computed(() =>
  isModalOverQuota.value
    ? (modalPantryTotal.value - Number(pantryQuota.value.remaining_balance)).toFixed(2)
    : '0.00'
);
const modalQuotaPercent = computed(() => {
  if (!pantryQuota.value.has_limit || !Number(pantryQuota.value.monthly_limit)) return 0;
  const used = Number(pantryQuota.value.used_amount) + modalPantryTotal.value;
  return Math.min(100, (used / Number(pantryQuota.value.monthly_limit)) * 100);
});

/* Data loading */
async function fetchClaims() {
  loading.value = true;
  try {
    const [yr, mo] = summaryMonth.value.split('-');
    const res = await api.get('/claims', {
      params: { employee_id: employee.value.id, role_code: roleCode.value, year: yr, month: mo }
    });
    claims.value = res.data.data || [];
    projectSummary.value = res.data.project_summary || [];
    profileBank.value = res.data.bank_account || null;
    notifications.value = res.data.notifications || [];
  } catch (e) {
    emit('notify', 'Failed to load claim records.');
  } finally {
    loading.value = false;
  }
}

watch(summaryMonth, fetchClaims);

async function fetchPantryQuota() {
  if (!hasPantryItem.value) return;
  try {
    const res = await api.get('/claims/pantry-quota', {
      params: {
        site: form.value.pantry_site,
        date: form.value.claim_date,
        exclude_claim_id: editing.value?.id || ''
      }
    });
    pantryQuota.value = res.data;
  } catch (e) {
    pantryQuota.value = { has_limit: false };
  }
}

watch(() => [form.value.pantry_site, form.value.claim_date, hasPantryItem.value], fetchPantryQuota);

/* Role-based data slices */
function isOwn(c) {
  return Number(c.employee_id) === Number(employee.value.id);
}

const myClaims = computed(() => claims.value.filter(c => isOwn(c)));

const backButtonLabel = computed(() => {
  if (viewMode.value === 'detail' && selectedDetail.value && !isOwn(selectedDetail.value.claim)) {
    return isHR.value ? '← Back to Company Claims' : '← Back to Team Claims';
  }
  return '← Back to My Claims';
});

const staffDisplayedClaims = computed(() =>
  myClaims.value.filter(c => {
    if (staffStatusFilter.value !== 'ALL') {
      if (staffStatusFilter.value === 'IN_PROGRESS' && !['PENDING_MANAGER', 'PENDING_HR', 'VERIFIED_HR'].includes(c.status)) return false;
      if (staffStatusFilter.value !== 'IN_PROGRESS' && c.status !== staffStatusFilter.value) return false;
    }
      if (staffSearch.value) {
      const q = staffSearch.value.toLowerCase();
      const matchProj = (c.project_name || '').toLowerCase().includes(q);
      const matchCat = (c.categories_summary || '').toLowerCase().includes(q);
      if (!matchProj && !matchCat) return false;
    }
    return true;
  })
);

const teamClaims = computed(() =>
  claims.value.filter(c => !isOwn(c) && c.status !== 'DRAFT')
);

const managerDisplayedClaims = computed(() => {
  let list = [];
  if (managerTab.value === 'pending') {
    list = teamClaims.value.filter(c => c.status === 'PENDING_MANAGER');
  } else if (managerTab.value === 'history') {
    list = teamClaims.value.filter(c => c.status !== 'PENDING_MANAGER');
  } else {
    list = myClaims.value;
  }

  return list.filter(c => {
    if (managerTab.value !== 'pending' && managerStatusFilter.value !== 'ALL') {
      if (managerStatusFilter.value === 'OVER_QUOTA') {
        if (Number(c.is_over_quota) !== 1) return false;
      } else if (managerStatusFilter.value === 'IN_PROGRESS') {
        if (!['PENDING_MANAGER', 'PENDING_HR', 'VERIFIED_HR'].includes(c.status)) return false;
      } else if (c.status !== managerStatusFilter.value) {
        return false;
      }
    }
    if (managerSearch.value) {
      const q = managerSearch.value.toLowerCase();
      const matchStaff = (c.employee_name || '').toLowerCase().includes(q);
      const matchProj = (c.project_name || '').toLowerCase().includes(q);
      const matchCat = (c.categories_summary || '').toLowerCase().includes(q);
      if (!matchStaff && !matchProj && !matchCat) return false;
    }
    return true;
  });
});

const hrMasterClaims = computed(() =>
  claims.value.filter(c => !['DRAFT', 'PENDING_MANAGER'].includes(c.status))
);

const dynamicProjectOptions = computed(() => {
  const fromClaims = hrMasterClaims.value.map(c => (c.project_name || '').trim()).filter(Boolean);
  return Array.from(new Set([...projectOptions, ...fromClaims])).sort();
});

const hrDisplayedClaims = computed(() =>
  hrMasterClaims.value.filter(c => {
    if (summaryMonth.value && c.claim_date && !String(c.claim_date).startsWith(summaryMonth.value)) return false;
    if (hrTypeFilter.value !== 'ALL' && c.claim_type !== hrTypeFilter.value) return false;
    if (hrStatusFilter.value === 'OVER_QUOTA') {
      if (Number(c.is_over_quota) !== 1) return false;
    } else if (hrStatusFilter.value !== 'ALL') {
      if (hrStatusFilter.value === 'IN_PROGRESS' && !['PENDING_HR', 'VERIFIED_HR'].includes(c.status)) return false;
      if (hrStatusFilter.value !== 'IN_PROGRESS' && c.status !== hrStatusFilter.value) return false;
    }
    if (projectFilter.value && c.project_name !== projectFilter.value) return false;
    if (searchQuery.value) {
      const q = searchQuery.value.toLowerCase();
      if (!(c.ref_no || '').toLowerCase().includes(q) && !(c.employee_name || '').toLowerCase().includes(q)) return false;
    }
    return true;
  })
);


/* Pagination (8 rekod per halaman) */
const PAGE_SIZE = 8;
const hrPage = ref(1);
const managerPage = ref(1);
const staffPage = ref(1);

watch(projectFilter, (newProj) => {
  if (newProj && hrTypeFilter.value !== 'ALL') {
    const hasMatchInCurrentTab = hrMasterClaims.value.some(c =>
      (!summaryMonth.value || (c.claim_date && String(c.claim_date).startsWith(summaryMonth.value))) &&
      c.project_name === newProj &&
      c.claim_type === hrTypeFilter.value
    );
    if (!hasMatchInCurrentTab) {
      hrTypeFilter.value = 'ALL';
    }
  }
});

watch([hrTypeFilter, hrStatusFilter, projectFilter, searchQuery, summaryMonth], () => { hrPage.value = 1; });
watch([managerTab], () => {
  managerPage.value = 1;
  managerSearch.value = '';
  managerStatusFilter.value = 'ALL';
});
watch([managerSearch, managerStatusFilter], () => { managerPage.value = 1; });
watch([staffSearch, staffStatusFilter], () => { staffPage.value = 1; });

const hrTotalPages = computed(() => Math.max(1, Math.ceil(hrDisplayedClaims.value.length / PAGE_SIZE)));
const hrPaginatedClaims = computed(() => {
  const start = (hrPage.value - 1) * PAGE_SIZE;
  return hrDisplayedClaims.value.slice(start, start + PAGE_SIZE);
});

const managerTotalPages = computed(() => Math.max(1, Math.ceil(managerDisplayedClaims.value.length / PAGE_SIZE)));
const managerPaginatedClaims = computed(() => {
  const start = (managerPage.value - 1) * PAGE_SIZE;
  return managerDisplayedClaims.value.slice(start, start + PAGE_SIZE);
});

const staffTotalPages = computed(() => Math.max(1, Math.ceil(staffDisplayedClaims.value.length / PAGE_SIZE)));
const staffPaginatedClaims = computed(() => {
  const start = (staffPage.value - 1) * PAGE_SIZE;
  return staffDisplayedClaims.value.slice(start, start + PAGE_SIZE);
});

/* Summary cards */
const projectSummaryWithPct = computed(() => {
  const monthClaims = hrMasterClaims.value.filter(c =>
    (!summaryMonth.value || (c.claim_date && String(c.claim_date).startsWith(summaryMonth.value))) &&
    c.status !== 'REJECTED'
  );
  const grouped = {};
  monthClaims.forEach(c => {
    const proj = (c.project_name || 'Unassigned').trim();
    if (!grouped[proj]) {
      grouped[proj] = { project_name: proj, total_spent: 0, total_claims: 0 };
    }
    grouped[proj].total_spent += parseFloat(c.approved_amount ?? c.net_amount) || 0;
    grouped[proj].total_claims += 1;
  });
  const list = Object.values(grouped).sort((a, b) => b.total_spent - a.total_spent);
  const totalAll = list.reduce((s, p) => s + p.total_spent, 0);
  return list.map((p, idx) => ({
    ...p,
    rank: idx + 1,
    pct: totalAll > 0 ? Math.round((p.total_spent / totalAll) * 100) : 0
  }));
});

const staffStats = computed(() => {
  const pendingList = myClaims.value.filter(c => ['PENDING_MANAGER', 'PENDING_HR', 'VERIFIED_HR'].includes(c.status));
  const paidList = myClaims.value.filter(c => c.status === 'PAID');
  return {
    pendingAmt: pendingList.reduce((s, c) => s + (parseFloat(c.net_amount) || 0), 0),
    pendingCount: pendingList.length,
    paidAmt: paidList.reduce((s, c) => s + (parseFloat(c.paid_amount || c.net_amount) || 0), 0),
    paidCount: paidList.length,
    rejectedCount: myClaims.value.filter(c => c.status === 'REJECTED').length
  };
});

const managerStats = computed(() => {
  const awaitingCount = teamClaims.value.filter(c => c.status === 'PENDING_MANAGER').length;
  const forwardedCount = teamClaims.value.filter(c => c.status !== 'PENDING_MANAGER' && c.status !== 'REJECTED').length;
  const deptSpending = teamClaims.value
    .filter(c => !['REJECTED', 'DRAFT'].includes(c.status))
    .reduce((s, c) => s + (parseFloat(c.net_amount) || 0), 0);
  return { awaitingCount, forwardedCount, deptSpending };
});

const hrStats = computed(() => {
  const monthFiltered = hrMasterClaims.value.filter(c =>
    !summaryMonth.value || (c.claim_date && String(c.claim_date).startsWith(summaryMonth.value))
  );
  const awaitingList = monthFiltered.filter(c => c.status === 'PENDING_HR');
  const verifiedList = monthFiltered.filter(c => c.status === 'VERIFIED_HR');
  const paidList = monthFiltered.filter(c => c.status === 'PAID');
  return {
    awaitingAmt: awaitingList.reduce((s, c) => s + (parseFloat(c.net_amount) || 0), 0),
    awaitingCount: awaitingList.length,
    verifiedAmt: verifiedList.reduce((s, c) => s + (parseFloat(c.approved_amount ?? c.net_amount) || 0), 0),
    verifiedCount: verifiedList.length,
    paidAmt: paidList.reduce((s, c) => s + (parseFloat(c.paid_amount || c.net_amount) || 0), 0),
    paidCount: paidList.length,
    allCount: monthFiltered.length,
    pettyCount: monthFiltered.filter(c => c.claim_type === 'PETTY_CASH').length,
    memoCount: monthFiltered.filter(c => c.claim_type === 'MEMO_PKN_KEDAH').length,
    otherCount: monthFiltered.filter(c => c.claim_type === 'OTHER').length
  };
});

/* Form calculations */
const totalAmount = computed(() =>
  form.value.items.reduce((sum, item) => sum + (parseFloat(item.amount) || 0), 0)
);
const netAmount = computed(() =>
  Math.max(0, totalAmount.value - (parseFloat(form.value.advancement_amount) || 0))
);
const pantryAmountInForm = computed(() =>
  form.value.items
    .filter(i => i.expense_category === 'PANTRY')
    .reduce((sum, item) => sum + (parseFloat(item.amount) || 0), 0)
);
const isOverQuota = computed(() =>
  hasPantryItem.value &&
  pantryQuota.value.has_limit &&
  pantryAmountInForm.value > Number(pantryQuota.value.remaining_balance)
);
const overQuotaDiff = computed(() =>
  isOverQuota.value
    ? (pantryAmountInForm.value - Number(pantryQuota.value.remaining_balance)).toFixed(2)
    : '0.00'
);
const quotaPercent = computed(() => {
  if (!pantryQuota.value.has_limit || !Number(pantryQuota.value.monthly_limit)) return 0;
  const used = Number(pantryQuota.value.used_amount) + pantryAmountInForm.value;
  return Math.min(100, (used / Number(pantryQuota.value.monthly_limit)) * 100);
});

const modalAdjustmentDiff = computed(() => {
  const m = actionModal.value;
  if (m.type !== 'VERIFY' || !m.claim) return 0;
  const approved = parseFloat(m.approved_amount);
  return Number.isNaN(approved) ? 0 : approved - (parseFloat(m.claim.net_amount) || 0);
});
const detailAdjustmentDiff = computed(() => {
  const c = selectedDetail.value?.claim;
  if (!c || c.approved_amount == null) return 0;
  return (parseFloat(c.approved_amount) || 0) - (parseFloat(c.net_amount) || 0);
});

/* Permission helpers */
function isManagerOrHrClaimant(c) {
  return ['MANAGER', 'LINE_MANAGER', 'HR_ADMIN', 'HR_MANAGER', 'OWNER_BOSS'].includes(c.claimant_role_code);
}
function canManagerAct(c) {
  return isManager.value && c.status === 'PENDING_MANAGER' && !isOwn(c);
}
function canVerify(c) {
  return isHR.value && ['PENDING_HR', 'KIV'].includes(c.status);
}
function canKiv(c) {
  return isHR.value && ['PENDING_HR', 'VERIFIED_HR'].includes(c.status) && !isOwn(c);
}

function canPay(c) {
  return isHR.value && c.status === 'VERIFIED_HR';
}
function canEdit(c) {
  return isOwn(c) && ['DRAFT', 'REJECTED', 'KIV'].includes(c.status);
}
function verifyLabel(c) {
  if (isOwn(c)) return 'Approve own claim';
  return isManagerOrHrClaimant(c) ? 'Approve' : 'Verify & Approve';
}

/* Detail view: only HR or the claim owner may see payment/bank info (hidden from Manager) */
const canSeePayment = computed(() => {
  const c = selectedDetail.value?.claim;
  if (!c) return false;
  if (!(isHR.value || isOwn(c))) return false;
  return ['VERIFIED_HR', 'PAID'].includes(c.status);
});

/* Receipt viewer */
const detailReceipts = computed(() => {
  if (!selectedDetail.value?.items) return [];
  return selectedDetail.value.items
    .filter(it => it.receipt_path || it.memo_path)
    .map((it, i) => {
      const path = it.receipt_path || it.memo_path;
      return {
        label: it.receipt_path ? `Receipt #${i + 1} (${it.expense_category})` : `Memo #${i + 1}`,
        url: `${API_BASE}/storage/${path}`,
        isPdf: String(path).toLowerCase().endsWith('.pdf')
      };
    });
});
const activeReceipt = computed(() => detailReceipts.value[activeReceiptIdx.value] || null);

/* Form actions */
function openForm() {
  editing.value = null;
  form.value = blankForm();
  pantryQuota.value = { has_limit: false };
  viewMode.value = 'form';
}

function closeForm() {
  editing.value = null;
  viewMode.value = 'list';
}

async function openEdit(c) {
  try {
    const res = await api.get('/claims/' + c.id);
    const { claim, items } = res.data;
    editing.value = claim;
    form.value = {
      claim_date: claim.claim_date || today(),
      claim_type: claim.claim_type || 'PETTY_CASH',
      project_name: claim.project_name || '',
      pantry_site: claim.pantry_site || 'HQ',
      payment_bank_name: claim.payment_bank_name || '',
      payment_account_no: claim.payment_account_no || '',
      advancement_amount: parseFloat(claim.advancement_amount) || 0,
      items: items.length
        ? items.map(it => ({
            uid: nextUid++,
            item_date: it.item_date || today(),
            expense_category: it.expense_category || '',
            description: it.description || '',
            receipt_no: it.receipt_no || '',
            payee_name: it.payee_name || '',
            medical_store_name: it.medical_store_name || '',
            distance_km: it.distance_km || '',
            amount: parseFloat(it.amount) || '',
            receipt: null,
            existing_receipt_path: it.receipt_path || null,
            memo: null,
            existing_memo_path: it.memo_path || null
          }))
        : [newItem(claim.claim_date)]
    };
    viewMode.value = 'form';
    await fetchPantryQuota();
  } catch (e) {
    emit('notify', 'Failed to load claim for editing.');
  }
}

const scanningReceipt = ref(false);
const ocrDuplicateWarning = ref('');
const scanningSlip = ref(false);
const ocrSlipMismatchWarning = ref('');
const ocrDetectedReceiptAmt = ref(null);
const ocrDetectedSlipAmt = ref(null);



const deleteItemModal = ref({
  open: false,
  idx: -1
});

function categoryLabel(val) {
  const found = expenseCategories.find(c => c.value === val);
  return found ? found.label : val || '-';
}

function saveItemModal() {
  const d = itemModal.value.data;
  if (!d.item_date) {
    emit('notify', 'Please select an expense date.');
    return;
  }
  if (!d.expense_category) {
    emit('notify', 'Please select an expense category.');
    return;
  }
  if (!(parseFloat(d.amount) > 0)) {
    emit('notify', 'Please enter a valid amount (RM).');
    return;
  }
  if (d.ocr_amount !== null && d.ocr_amount !== undefined && d.ocr_amount !== '') {
    const typedAmt = parseFloat(d.amount);
    const scannedAmt = parseFloat(d.ocr_amount);
    if (!Number.isNaN(typedAmt) && !Number.isNaN(scannedAmt) && Math.abs(typedAmt - scannedAmt) > 0.05) {
      emit('notify', `Amount (RM ${typedAmt.toFixed(2)}) must match scanned receipt total (RM ${scannedAmt.toFixed(2)}).`);
      return;
    }
  }
  if (!d.description || !d.description.trim()) {
    emit('notify', 'Please enter the expense description.');
    return;
  }
  if (d.expense_category === 'MEDICAL' && (!d.medical_store_name || !d.medical_store_name.trim())) {
    emit('notify', 'Please enter the clinic / pharmacy name.');
    return;
  }

  const isManualUnverified = (d.ocr_amount === null || d.ocr_amount === undefined || d.ocr_amount === '');
  const cleanDesc = d.description.replace(/\s*\[Unverified Receipt - Manual\]$/i, '').trim();
  const finalItem = {
    ...d,
    description: isManualUnverified ? `${cleanDesc} [Unverified Receipt - Manual]` : cleanDesc
  };

  if (itemModal.value.editIdx >= 0) {
    form.value.items[itemModal.value.editIdx] = finalItem;
    emit('notify', 'Expense item updated.');
  } else {
    form.value.items.push({ ...finalItem, uid: nextUid++ });
    emit('notify', 'Expense item added.');
  }
  itemModal.value.open = false;
}

function confirmDeleteItem(idx) {
  deleteItemModal.value = { open: true, idx };
}

function executeDeleteItem() {
  if (deleteItemModal.value.idx >= 0) {
    form.value.items.splice(deleteItemModal.value.idx, 1);
    emit('notify', 'Expense item deleted.');
  }
  deleteItemModal.value = { open: false, idx: -1 };
}

function openAddItemModal() {
  ocrDuplicateWarning.value = '';
  itemModal.value = {
    open: true,
    editIdx: -1,
    dragging: false,
    data: newItem(form.value.claim_date)
  };
}

function openEditItemModal(idx) {
  ocrDuplicateWarning.value = '';
  const src = form.value.items[idx];
  itemModal.value = {
    open: true,
    editIdx: idx,
    dragging: false,
    data: { ...src }
  };
}

function validateAndSetModalFile(file) {
  if (!file) return;
  const name = (file.name || '').toLowerCase();
  const isPdf = file.type === 'application/pdf' || name.endsWith('.pdf');
  const isImg = (file.type && file.type.startsWith('image/')) || name.endsWith('.jpg') || name.endsWith('.jpeg') || name.endsWith('.png');
  if (!isPdf && !isImg) {
    emit('notify', 'Receipt format must be JPEG, PNG, or PDF only.');
    return;
  }
  if (file.size > 5 * 1024 * 1024) {
    emit('notify', 'Receipt file size exceeds the 5MB maximum limit.');
    return;
  }
  itemModal.value.data.receipt = file;
  runReceiptOcr(file);
}

function onModalReceiptChange(e) {
  const file = e.target.files ? e.target.files[0] : null;
  validateAndSetModalFile(file);
  if (e.target) e.target.value = '';
}

function onModalReceiptDrop(e) {
  itemModal.value.dragging = false;
  const file = e.dataTransfer?.files ? e.dataTransfer.files[0] : null;
  validateAndSetModalFile(file);
}

async function runReceiptOcr(file) {
  scanningReceipt.value = true;
  ocrDuplicateWarning.value = '';
  try {
    const fd = new FormData();
    fd.append('file', file);
    fd.append('mode', 'RECEIPT');
    const res = await api.post('/claims/scan-receipt', fd, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });
    if (res.data?.status === 'success' && res.data.data) {
      const d = res.data.data;
      if (d.date) itemModal.value.data.item_date = d.date;
      if (d.amount !== null && d.amount !== undefined) {
        const parsedAmt = Number(d.amount);
        if (!Number.isNaN(parsedAmt)) {
          itemModal.value.data.ocr_amount = parsedAmt;
          itemModal.value.data.amount = parsedAmt.toFixed(2);
        }
      }
      if (d.receipt_no) itemModal.value.data.receipt_no = String(d.receipt_no).trim();
      if (d.category && expenseCategories.some(c => c.value === d.category)) {
        itemModal.value.data.expense_category = d.category;
      }
      const descParts = [d.merchant, d.description].filter(Boolean);
      if (descParts.length) {
        itemModal.value.data.description = descParts.join(' - ');
      }
      if (d.category === 'MEDICAL' && d.merchant) {
        itemModal.value.data.medical_store_name = d.merchant;
      }
      if (res.data.is_duplicate_receipt && d.receipt_no) {
        ocrDuplicateWarning.value = `Duplicate Receipt Detected: Receipt ID "${d.receipt_no}" was already claimed previously.`;
      }
      emit('notify', 'Receipt scanned & auto-filled via OCR!');
    } else if (res.data?.message) {
      emit('notify', res.data.message);
    }
  } catch (err) {
    emit('notify', 'OCR scan failed: ' + (err.response?.data?.message || err.message));
  } finally {
    scanningReceipt.value = false;
  }
}

async function runSlipOcr(file) {
  scanningSlip.value = true;
  ocrSlipMismatchWarning.value = '';
  ocrDetectedSlipAmt.value = null;
  try {
    const fd = new FormData();
    fd.append('file', file);
    fd.append('mode', 'PAYMENT_SLIP');
    const res = await api.post('/claims/scan-receipt', fd, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });
    if (res.data?.status === 'success' && res.data.data) {
      const d = res.data.data;
      if (d.reference_no) actionModal.value.payment_reference = String(d.reference_no).trim();
      if (d.date) actionModal.value.payment_date = d.date;
      if (d.amount !== null && d.amount !== undefined) {
        const slipAmt = parseFloat(d.amount);
        if (!Number.isNaN(slipAmt)) {
          ocrDetectedSlipAmt.value = slipAmt;
          const expectedAmt = parseFloat(actionModal.value.paid_amount) || 0;
          if (Math.abs(slipAmt - expectedAmt) > 0.05) {
            ocrSlipMismatchWarning.value = `Blocked: Slip amount (RM ${slipAmt.toFixed(2)}) does not match payable amount (RM ${expectedAmt.toFixed(2)}).`;
          }
        }
      }
      emit('notify', 'Payment slip scanned via OCR!');
    } else if (res.data?.message) {
      emit('notify', res.data.message);
    }
  } catch (err) {
    emit('notify', 'Slip OCR failed: ' + (err.response?.data?.message || err.message));
  } finally {
    scanningSlip.value = false;
  }
}

const slipDragging = ref(false);

function setValidatedSlipFile(file) {
  if (!file) return;
  const name = (file.name || '').toLowerCase();
  const isPdf = file.type === 'application/pdf' || name.endsWith('.pdf');
  const isImg = (file.type && file.type.startsWith('image/')) || name.endsWith('.jpg') || name.endsWith('.jpeg') || name.endsWith('.png');
  if (!isPdf && !isImg) {
    emit('notify', 'Payment slip format must be JPEG, PNG, or PDF only.');
    return;
  }
  if (file.size > 5 * 1024 * 1024) {
    emit('notify', 'Payment slip file size exceeds the 5MB maximum limit.');
    return;
  }
  actionModal.value.payment_slip = file;
  runSlipOcr(file);
}

function onSlipChange(e) {
  const file = e.target.files ? e.target.files[0] : null;
  setValidatedSlipFile(file);
  if (e.target) e.target.value = '';
}

function onSlipDrop(e) {
  slipDragging.value = false;
  const file = e.dataTransfer?.files ? e.dataTransfer.files[0] : null;
  setValidatedSlipFile(file);
}
function receiptLabel(item) {
  if (item.receipt) return '✓ ' + item.receipt.name;
  if (item.existing_receipt_path) return '✓ Uploaded';
  return 'Upload';
}
function memoLabel(item) {
  if (item.memo) return '✓ ' + item.memo.name;
  if (item.existing_memo_path) return '✓ Memo uploaded';
  return 'Upload memo';
}

async function submitClaim(overQuotaFlag = false, isDraft = false) {
  if (!form.value.project_name.trim()) {
    emit('notify', 'Please select or enter a project name.');
    return;
  }
  if (isHR.value && (!form.value.payment_bank_name || !form.value.payment_account_no.trim())) {
    emit('notify', 'Please select a bank and enter the account number.');
    return;
  }
  if (!form.value.items.length) {
    emit('notify', 'Please click + Add Claim to add at least one expense item.');
    return;
  }
  for (let i = 0; i < form.value.items.length; i++) {
    const it = form.value.items[i];
    if (!it.expense_category) {
      emit('notify', `Row ${i + 1}: Please select an expense category.`);
      return;
    }
    if (!it.description.trim() || !(parseFloat(it.amount) > 0)) {
      emit('notify', `Row ${i + 1}: Description and amount (> 0) are required.`);
      return;
    }
    if (parseFloat(it.distance_km) > 150 && !it.memo && !it.existing_memo_path && !isDraft) {
      emit('notify', `Row ${i + 1}: Travel over 150 km one way requires an approved memo upload.`);
      return;
    }
  }

  const fd = new FormData();
  fd.append('employee_id', employee.value.id);
  fd.append('role_code', roleCode.value);
  fd.append('claim_type', form.value.claim_type);
  fd.append('project_name', form.value.project_name);
  if (hasPantryItem.value) fd.append('pantry_site', form.value.pantry_site);
  if (isHR.value) {
    fd.append('payment_bank_name', form.value.payment_bank_name);
    fd.append('payment_account_no', form.value.payment_account_no);
  }
  fd.append('claim_date', form.value.claim_date);
  fd.append('advancement_amount', form.value.advancement_amount || 0);
  fd.append('is_over_quota', overQuotaFlag ? '1' : '0');
  fd.append('is_draft', isDraft ? '1' : '0');

  form.value.items.forEach((item, idx) => {
    const k = `items[${idx}]`;
    fd.append(`${k}[item_date]`, item.item_date);
    fd.append(`${k}[expense_category]`, item.expense_category);
    fd.append(`${k}[description]`, item.description);
    fd.append(`${k}[receipt_no]`, item.receipt_no || '');
    fd.append(`${k}[payee_name]`, item.payee_name || '');
    fd.append(`${k}[medical_store_name]`, item.medical_store_name || '');
    fd.append(`${k}[distance_km]`, item.distance_km || '');
    fd.append(`${k}[amount]`, item.amount);
    if (item.receipt) fd.append(`${k}[receipt]`, item.receipt);
    else if (item.existing_receipt_path) fd.append(`${k}[existing_receipt_path]`, item.existing_receipt_path);
    if (item.memo) fd.append(`${k}[memo]`, item.memo);
    else if (item.existing_memo_path) fd.append(`${k}[existing_memo_path]`, item.existing_memo_path);
  });

  try {
    const url = editing.value ? `/claims/${editing.value.id}/resubmit` : '/claims';
    const res = await api.post(url, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    emit('notify', res.data.message);
    editing.value = null;
    viewMode.value = 'list';
    await fetchClaims();
  } catch (err) {
    emit('notify', err.response?.data?.message || 'Please check all required fields.');
  }
}

/* Detail view & actions */
async function openDetail(id) {
  try {
    const res = await api.get('/claims/' + id);
    selectedDetail.value = res.data;
    activeReceiptIdx.value = 0;
    viewMode.value = 'detail';
  } catch (e) {
    emit('notify', 'Failed to load claim details.');
  }
}

function openAction(type, claim) {
  ocrSlipMismatchWarning.value = '';
  ocrDetectedSlipAmt.value = null;
  const approved = parseFloat(claim.approved_amount ?? claim.net_amount) || 0;
  const alreadyPaid = parseFloat(claim.paid_amount) || 0;
  const remainingDue = Math.max(0, approved - alreadyPaid);
  actionModal.value = {
    open: true,
    type,
    claim,
    remarks: '',
    approved_amount: claim.net_amount,
    paid_amount: remainingDue.toFixed(2),
    payment_date: today(),
    payment_reference: '',
    payment_slip: null
  };
}

async function submitAction() {
  const { type, claim } = actionModal.value;

  if (type === 'REJECT' && !actionModal.value.remarks.trim()) {
    emit('notify', 'Rejection reason is required.');
    return;
  }
  if (type === 'VERIFY') {
    const appAmt = parseFloat(actionModal.value.approved_amount);
    const maxAmt = parseFloat(claim.net_amount);
    if (Number.isNaN(appAmt) || appAmt < 0 || appAmt > maxAmt) {
      emit('notify', `Approved amount cannot exceed claimed amount (RM ${maxAmt.toFixed(2)}).`);
      return;
    }
    if (isOwn(claim) && !actionModal.value.remarks.trim()) {
      emit('notify', 'A remark / approval reference is required for your own claim.');
      return;
    }
    
  }
  if (['REJECT', 'KIV'].includes(type) && !actionModal.value.remarks.trim()) {
    emit('notify', type === 'KIV' ? 'KIV reason is required.' : 'Decline reason is required.');
    return;
  }

  try {
    if (type === 'APPROVE') {
      await api.post('/claims/' + claim.id + '/approve', {
        actor_employee_id: employee.value.id,
        remarks: actionModal.value.remarks
      });
    } else if (type === 'KIV') {
      await api.post('/claims/' + claim.id + '/kiv', {
        actor_employee_id: employee.value.id,
        remarks: actionModal.value.remarks
      });
    } else if (type === 'REJECT') {
      await api.post('/claims/' + claim.id + '/reject', {
        actor_employee_id: employee.value.id,
        role_code: roleCode.value,
        remarks: actionModal.value.remarks
      });
    } else if (type === 'VERIFY') {
      await api.post('/claims/' + claim.id + '/verify', {
        actor_employee_id: employee.value.id,
        approved_amount: actionModal.value.approved_amount,
        remarks: actionModal.value.remarks
      });
    } else if (type === 'PAY') {
      const payAmt = parseFloat(actionModal.value.paid_amount);
      const maxBal = parseFloat(claim.balance_amount ?? (claim.approved_amount ?? claim.net_amount)) || 0;
      if (Number.isNaN(payAmt) || payAmt <= 0 || payAmt > maxBal + 0.009) {
        emit('notify', `Paid amount cannot exceed remaining balance (RM ${maxBal.toFixed(2)}).`);
        return;
      }
      if (ocrDetectedSlipAmt.value !== null && Math.abs(ocrDetectedSlipAmt.value - payAmt) > 0.05) {
        emit('notify', `Cannot record payment: Uploaded slip amount (RM ${ocrDetectedSlipAmt.value.toFixed(2)}) must match Paid Amount (RM ${payAmt.toFixed(2)}).`);
        return;
      }
      const fd = new FormData();
      fd.append('actor_employee_id', employee.value.id);
      fd.append('paid_amount', actionModal.value.paid_amount);
      fd.append('payment_date', actionModal.value.payment_date);
      fd.append('payment_reference', actionModal.value.payment_reference);
      if (actionModal.value.payment_slip) fd.append('payment_slip', actionModal.value.payment_slip);
      await api.post('/claims/' + claim.id + '/pay', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    }
    actionModal.value.open = false;
    const successMap = {
      APPROVE: 'Claim approved and forwarded to HR.',
      VERIFY: `Claim approved (RM ${Number(actionModal.value.approved_amount || 0).toFixed(2)}).`,
      PAY: `Payment of RM ${Number(actionModal.value.paid_amount || 0).toFixed(2)} recorded.`,
      KIV: 'Claim placed on KIV.',
      REJECT: 'Claim declined.'
    };
    emit('notify', successMap[type] || 'Claim status updated.');
    await fetchClaims();
    if (viewMode.value === 'detail') await openDetail(claim.id);
  } catch (err) {
    emit('notify', err.response?.data?.message || 'Error updating action.');
  }
}


/* Digital Signature Helpers untuk Cetakan Baucar */
const approverSignInfo = computed(() => {
  const logs = selectedDetail.value?.logs || [];
  const hrLog = logs.find(l => ['VERIFIED_HR', 'APPROVED_HR'].includes(l.action_label));
  if (hrLog) {
    return {
      name: hrLog.actor_name,
      role: 'HR Admin / Approver',
      date: formatDate(hrLog.created_at),
      signed: true
    };
  }
  const mgrLog = logs.find(l => l.action_label === 'APPROVED_MANAGER');
  if (mgrLog) {
    return {
      name: mgrLog.actor_name,
      role: 'Department Manager',
      date: formatDate(mgrLog.created_at),
      signed: true
    };
  }
  return { name: 'Pending Approval', role: 'HR / Department Manager', date: '-', signed: false };
});

const paidSignInfo = computed(() => {
  const c = selectedDetail.value?.claim;
  if (!c) return { signed: false, date: '-' };
  if (c.status === 'PAID' || parseFloat(c.paid_amount) > 0) {
    return {
      signed: true,
      date: formatDate(c.payment_date),
      ref: c.payment_reference || '-'
    };
  }
  return { signed: false, date: '-' };
});

function printClaim() {
  window.print();
}

const readNotifIds = ref(JSON.parse(localStorage.getItem('claim_read_notifs_' + employee.value.id) || '[]'));

const unreadNotifications = computed(() =>
  notifications.value.filter(n => !readNotifIds.value.includes(n.id))
);

function openNotification(n) {
  if (!readNotifIds.value.includes(n.id)) {
    readNotifIds.value.push(n.id);
    localStorage.setItem('claim_read_notifs_' + employee.value.id, JSON.stringify(readNotifIds.value));
  }
  showNotif.value = false;
  openDetail(n.claim_id);
}

function clearAllNotifications() {
  readNotifIds.value = Array.from(new Set([...readNotifIds.value, ...notifications.value.map(n => n.id)]));
  localStorage.setItem('claim_read_notifs_' + employee.value.id, JSON.stringify(readNotifIds.value));
}


/* Labels */
function isClaimOverQuota(c) {
  return Number(c?.is_over_quota) === 1;
}

function formatClaimType(t) {
  if (t === 'PETTY_CASH') return 'Petty Cash';
  if (t === 'MEMO_PKN_KEDAH') return 'Memo/Claim PKN, Kedah';
  return 'Other Claims';
}

function formatStatusLabel(c) {
  const s = typeof c === 'string' ? c : c.status;
  if (['PENDING_MANAGER', 'PENDING_HR', 'VERIFIED_HR'].includes(s)) return 'In Progress';
  if (s === 'KIV') return 'KIV';
  if (s === 'PAID') return 'Paid';
  if (s === 'REJECTED') return 'Decline';
  if (s === 'DRAFT') return 'Draft';
  return s;
}

function formatStatusStage(c) {
  if (typeof c !== 'object') return '';
  if (c.status === 'PENDING_MANAGER') return 'Pending Manager';
  if (c.status === 'PENDING_HR') return 'Pending HR';
  if (c.status === 'VERIFIED_HR') {
    if (parseFloat(c.paid_amount) > 0 && parseFloat(c.balance_amount) > 0) return 'Partially Paid';
    return isManagerOrHrClaimant(c) ? 'Approved by HR' : 'Verified by HR';
  }
  return '';
}


function formatActionLabel(label) {
  const map = {
    SUBMITTED: 'Submitted By',
    SAVED_DRAFT: 'Saved as Draft By',
    RESUBMITTED: 'Resubmitted By',
    APPROVED_MANAGER: 'Approved By (Manager)',
    VERIFIED_HR: 'Verified By (HR)',
    APPROVED_HR: 'Approved By (HR)',
    PAID: 'Paid By (HR)',
    REJECTED: 'Declined By',
    KIV: 'Placed on KIV By'
  };
  return map[label] || label;
}

function statusPillClass(s) {
  if (s === 'PAID') return 'pill green';
  if (s === 'KIV') return 'pill amber';
  if (['VERIFIED_HR', 'PENDING_HR', 'PENDING_MANAGER'].includes(s)) return 'pill blue';
  if (s === 'REJECTED') return 'pill red';
  return 'pill';
}

function modalTitle(type, claim) {
  if (type === 'APPROVE') return 'Approve Claim';
  if (type === 'REJECT') return 'Decline Claim';
  if (type === 'KIV') return 'Place Claim on KIV';
  if (type === 'VERIFY') {
    if (isOwn(claim)) return 'Approve Own Claim';
    return isManagerOrHrClaimant(claim) ? 'Approve Claim (HR)' : 'Verify & Approve (HR)';
  }
  
  return 'Record Payment (HR)';
}

function remarksLabel(type, claim) {
  if (type === 'REJECT') return 'Decline Reason *';
  if (type === 'KIV') return 'KIV Reason *';
  if (type === 'VERIFY' && isOwn(claim)) return 'Approval Reference / Boss Remark *';
  return 'Remarks (Optional)';
}

watch(() => props.openClaimId, async (newId) => {
  if (newId) {
    await openDetail(newId);
    emit('clear-open-claim');
  }
});

onMounted(async () => {
  await fetchClaims();
  if (props.openClaimId) {
    await openDetail(props.openClaimId);
    emit('clear-open-claim');
  }
});
</script>

<template>
  <div class="claim-view">
    <!-- ================= LIST VIEW ================= -->
        <template v-if="viewMode === 'list'">
      <div class="page-head">
        <div>
          <h2>{{ dashTitle }}</h2>
          <p v-if="dashSubtitle" class="hint">{{ dashSubtitle }}</p>
        </div>
        <div class="head-actions" style="position: relative; display: flex; gap: 8px; align-items: center;">
          <div v-if="isHR" class="role-switch">
            <button class="btn btn-sm" :class="{ 'btn-primary': hrViewTab === 'company' }" @click="hrViewTab = 'company'">
              Company ({{ hrStats.allCount }})
            </button>
            <button class="btn btn-sm" :class="{ 'btn-primary': hrViewTab === 'my' }" @click="hrViewTab = 'my'">
              My Claims ({{ myClaims.length }})
            </button>
          </div>

          <a v-if="isHR && hrViewTab === 'company'" class="btn" :href="exportUrl" target="_blank">
            ↓ Export to Excel / CSV
          </a>
          <button v-if="!isHR || hrViewTab === 'my'" class="btn btn-primary" @click="openForm">+ New Claim</button>
        </div>
      </div>


      <!-- ===== HR: Company Claims Master ===== -->
      <template v-if="isHR && hrViewTab === 'company'">
        <div class="stat-grid-3" style="margin-bottom: 14px;">
          <div class="card">
            <div class="stat-top"><small>Awaiting HR Verification</small></div>
            <div class="stat-val">RM {{ money(hrStats.awaitingAmt) }}</div>
            <div class="hint">{{ pluralClaim(hrStats.awaitingCount) }}</div>
          </div>
          <div class="card">
            <div class="stat-top"><small>Ready for Payment (Verified)</small></div>
            <div class="stat-val">RM {{ money(hrStats.verifiedAmt) }}</div>
            <div class="hint">{{ pluralClaim(hrStats.verifiedCount) }}</div>
          </div>
          <div class="card">
            <div class="stat-top"><small>Paid</small></div>
            <div class="stat-val">RM {{ money(hrStats.paidAmt) }}</div>
            <div class="hint">{{ pluralClaim(hrStats.paidCount) }}</div>
          </div>
        </div>

        <div class="card" style="margin-bottom: 14px;">
          <div class="card-head-row">
            <div>
              <div class="section-title" style="margin-bottom: 2px;">Project Summary</div>
            </div>
            <div style="display: flex; gap: 8px; align-items: center;">
              <input v-model="summaryMonth" type="month" style="width: 160px;" />
            </div>
          </div>

          <div class="project-grid">
            <div
              v-for="p in projectSummaryWithPct"
              :key="p.project_name"
              class="project-card"
              :class="{ active: projectFilter === p.project_name }"
              @click="projectFilter = projectFilter === p.project_name ? '' : p.project_name"
            >
              <div style="display: flex; justify-content: space-between;">
                <strong>{{ p.project_name }}</strong>
                <span class="hint">#{{ p.rank }}</span>
              </div>
              <div class="stat-val" style="font-size: 16px;">RM {{ money(p.total_spent) }}</div>
              <div class="hint">{{ p.pct }}% of total · {{ pluralClaim(p.total_claims) }}</div>
            </div>
            <div v-if="!projectSummaryWithPct.length" class="hint">No project spending recorded for this month.</div>
          </div>
        </div>

        <div class="card">
          <div class="filter-row" style="grid-template-columns: minmax(180px, 1.6fr) 1fr 1fr 1fr; margin-bottom: 12px;">
            <input v-model="searchQuery" type="text" placeholder="Search Ref No / Name" />
            <select v-model="hrTypeFilter">
              <option value="ALL">All Claim Types ({{ hrStats.allCount }})</option>
              <option value="PETTY_CASH">Petty Cash ({{ hrStats.pettyCount }})</option>
              <option value="MEMO_PKN_KEDAH">Memo/Claim PKN, Kedah ({{ hrStats.memoCount }})</option>
              <option value="OTHER">Other Claims ({{ hrStats.otherCount }})</option>
            </select>
            <select v-model="projectFilter">
              <option value="">All Projects</option>
              <option v-for="p in dynamicProjectOptions" :key="p" :value="p">{{ p }}</option>
            </select>
            <select v-model="hrStatusFilter">
              <option value="ALL">All Statuses</option>
              <option value="IN_PROGRESS">In Progress</option>
              <option value="KIV">KIV</option>
              <option value="PAID">Paid</option>
              <option value="OVER_QUOTA">Over Quota</option>
              <option value="REJECTED">Decline</option>
            </select>
          </div>

          <div style="overflow-x: auto;">
            <div class="table-scroll">
            <table class="claim-table hr-compact-table">
              <thead>
                <tr>
                  <th>Ref No</th>
                  <th>Name</th>
                  <th>Status</th>
                  <th style="text-align: center;">HR ACTIONS</th>
                  <th>Date of Claim</th>
                  <th>Project</th>
                  <th>Claim Type</th>
                  <th>Amount</th>
                  <th>Approved Amt</th>
                  <th>Date of Payment</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="loading"><td colspan="10" class="empty-cell">Loading...</td></tr>
                <tr v-else-if="!hrDisplayedClaims.length">
                  <td colspan="10" class="empty-cell">
                    No matching records for the current filter combination.
                    <button
                      type="button"
                      class="table-link-btn primary"
                      style="margin-left: 6px;"
                      @click="hrTypeFilter = 'ALL'; hrStatusFilter = 'ALL'; projectFilter = ''; searchQuery = '';"
                    >
                      Reset all filters
                    </button>
                  </td>
                </tr>
                <tr v-for="c in hrPaginatedClaims" :key="c.id" class="clickable" @click="openDetail(c.id)">
                  <td><strong class="ref-link">{{ c.ref_no }}</strong></td>
                  <td>{{ c.employee_name }}</td>
                    <td>
                     <span :class="statusPillClass(c.status)">{{ formatStatusLabel(c) }}</span>
                     <small v-if="formatStatusStage(c)" class="hint" style="display:block;margin-top:2px">
                     {{ formatStatusStage(c) }}
                     </small>
                    </td>
                  
                    
                  <td @click.stop>
  <div class="action-row" style="gap: 6px; justify-content: center;">
    <button v-if="canVerify(c)" class="icon-btn primary" :title="isOwn(c) ? 'Review Own Claim' : 'Review & Approve'" @click="openDetail(c.id)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
    </button>
    <button v-else-if="canPay(c)" class="icon-btn success" title="Record Payment" @click="openAction('PAY', c)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
    </button>
    <button v-else class="icon-btn" title="View Details" @click="openDetail(c.id)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>
</td>

                  
                  <td>{{ formatDate(c.claim_date) }}</td>
                  <td>{{ c.project_name }}</td>
                  <td>{{ formatClaimType(c.claim_type) }}</td>
                  <td>
                    <div>RM {{ money(c.net_amount) }}</div>
                    <div v-if="isClaimOverQuota(c)" style="font-size: 10px; font-weight: 700; color: #dc2626; line-height: 1.2;">
                      Over Quota
                    </div>
                  </td>
                  <td>{{ c.approved_amount != null ? 'RM ' + money(c.approved_amount) : '-' }}</td>
                  <td>{{ formatDate(c.payment_date) }}</td>
                </tr>
              </tbody>
            </table>
            </div>
          </div>
          <div class="pagination-bar">
            <div class="hint">
              Showing {{ hrDisplayedClaims.length ? ((hrPage - 1) * PAGE_SIZE + 1) : 0 }}–{{ Math.min(hrPage * PAGE_SIZE, hrDisplayedClaims.length) }} of {{ hrDisplayedClaims.length }} records
            </div>
            <div v-if="hrTotalPages > 1" class="pagination-controls">
              <button class="btn btn-sm" :disabled="hrPage <= 1" @click="hrPage--">‹ Prev</button>
              <span class="hint">Page {{ hrPage }} of {{ hrTotalPages }}</span>
              <button class="btn btn-sm" :disabled="hrPage >= hrTotalPages" @click="hrPage++">Next ›</button>
            </div>
          </div>
            
  </div>
</template>

      <!-- ===== Manager Dashboard ===== -->
      <template v-else-if="isManager">
        <div class="stat-grid-3" style="margin-bottom: 14px;">
          <div class="card">
            <div class="stat-top"><small>Awaiting My Approval</small></div>
            <div class="stat-val">{{ pluralClaim(managerStats.awaitingCount) }}</div>
            <div class="hint">Pending your review</div>
          </div>
          <div class="card">
            <div class="stat-top"><small>Forwarded to HR</small></div>
            <div class="stat-val">{{ pluralClaim(managerStats.forwardedCount) }}</div>
            <div class="hint">Approved &amp; processed by HR</div>
          </div>
          <div class="card">
            <div class="stat-top"><small>Department Spending</small></div>
            <div class="stat-val">RM {{ money(managerStats.deptSpending) }}</div>
            <div class="hint">Total active team claims</div>
          </div>
        </div>

        <div class="card" style="padding: 0;">
          <div class="single-tab-bar">
            <button class="tab-link" :class="{ active: managerTab === 'pending' }" @click="managerTab = 'pending'">
              Needs Approval
              <span class="count-badge">{{ managerStats.awaitingCount }}</span>
            </button>
            <button class="tab-link" :class="{ active: managerTab === 'history' }" @click="managerTab = 'history'">
              Tracking History to HR
            </button>
            <button class="tab-link" :class="{ active: managerTab === 'my' }" @click="managerTab = 'my'">
              My Claims ({{ myClaims.length }})
            </button>
          </div>

          <div style="padding: 14px; overflow-x: auto;">
            <div
              class="filter-row"
              :style="{
                gridTemplateColumns: managerTab === 'pending' ? 'minmax(220px, 360px)' : 'minmax(220px, 360px) auto',
                marginBottom: '10px'
              }"
            >
              <input
                v-model="managerSearch"
                type="text"
                :placeholder="managerTab === 'my' ? 'Search Project / Category' : 'Search Staff / Project / Category'"
              />
              <select v-if="managerTab !== 'pending'" v-model="managerStatusFilter" style="width: 155px;">
                <option value="ALL">All Statuses</option>
                <option v-if="managerTab === 'my'" value="DRAFT">Draft</option>
                <option value="IN_PROGRESS">In Progress</option>
                <option value="KIV">KIV</option>
                <option value="PAID">Paid</option>
                <option v-if="managerTab === 'history'" value="OVER_QUOTA">Over Quota</option>
                <option value="REJECTED">Decline</option>
              </select>
            </div>
            <table class="claim-table">
              <thead>
                <tr>
                  
                  <th v-if="managerTab !== 'my'">Staff</th>
                  <th>Claim Date</th>
                  <th>Project</th>
                  <th>Expense Category</th>
                  <th>Net Amount</th>
                  <th>Status</th>
                  <th style="text-align: center;">ACTIONS</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="loading"><td :colspan="managerTab === 'my' ? 6 : 7" class="empty-cell">Loading...</td></tr>
                <tr v-else-if="!managerDisplayedClaims.length"><td :colspan="managerTab === 'my' ? 6 : 7" class="empty-cell">No claims found.</td></tr>
                <tr v-for="c in managerPaginatedClaims" :key="c.id" class="clickable" @click="openDetail(c.id)">
                  
                  <td v-if="managerTab !== 'my'">{{ c.employee_name }}</td>
                  <td>{{ formatDate(c.claim_date) }}</td>
                  <td>{{ c.project_name }}</td>
                  <td>{{ c.categories_summary }}</td>
                  <td>
                    <div>RM {{ money(c.net_amount) }}</div>
                    <div v-if="managerTab !== 'my' && isClaimOverQuota(c)" style="font-size: 10px; font-weight: 700; color: #dc2626; line-height: 1.2;">
                      Over Quota
                    </div>
                  </td>
                  <td>
                  <span :class="statusPillClass(c.status)">{{ formatStatusLabel(c) }}</span>
                  <small v-if="formatStatusStage(c)" class="hint" style="display:block;margin-top:2px">
                  {{ formatStatusStage(c) }}
                  </small>
                  </td>

              <td @click.stop style="text-align: center;">
                <div class="action-row" style="gap: 6px; justify-content: center;">
                  <template v-if="canManagerAct(c)">
                    <button class="icon-btn primary" title="Approve" @click="openAction('APPROVE', c)">
                     <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="20 6 9 17 4 12"/></svg>
                    </button>
                    <button class="icon-btn danger" title="Decline" @click="openAction('REJECT', c)">
                     <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                  </template>
                    <button v-else-if="canEdit(c)" class="icon-btn primary" title="Edit & Resubmit" @click="openEdit(c)">
                     <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    </button>
                    <button v-else class="icon-btn" title="View Details" @click="openDetail(c.id)">
                     <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
              </td>

                </tr>
              </tbody>
            </table>
          </div>
          <div class="pagination-bar" style="padding: 0 14px 14px;">
            <div class="hint">
              Showing {{ managerDisplayedClaims.length ? ((managerPage - 1) * PAGE_SIZE + 1) : 0 }}–{{ Math.min(managerPage * PAGE_SIZE, managerDisplayedClaims.length) }} of {{ managerDisplayedClaims.length }} claims
            </div>
            <div v-if="managerTotalPages > 1" class="pagination-controls">
              <button class="btn btn-sm" :disabled="managerPage <= 1" @click="managerPage--">‹ Prev</button>
              <span class="hint">Page {{ managerPage }} of {{ managerTotalPages }}</span>
              <button class="btn btn-sm" :disabled="managerPage >= managerTotalPages" @click="managerPage++">Next ›</button>
            </div>
          </div>
        </div>
      </template>

      <!-- ===== Staff Dashboard (also HR "My Claims") ===== -->
      <template v-else>
        <div class="stat-grid-3" style="margin-bottom: 14px;">
          <div class="card">
            <div class="stat-top"><small>In Progress</small></div>
            <div class="stat-val">RM {{ money(staffStats.pendingAmt) }}</div>
            <div class="hint">{{ pluralClaim(staffStats.pendingCount) }} awaiting Manager / HR</div>
          </div>
          <div class="card">
            <div class="stat-top"><small>Paid</small></div>
            <div class="stat-val">RM {{ money(staffStats.paidAmt) }}</div>
            <div class="hint">{{ pluralClaim(staffStats.paidCount) }} paid</div>
          </div>
          <div class="card">
            <div class="stat-top"><small>Rejected / Needs Revision</small></div>
            <div class="stat-val">{{ staffStats.rejectedCount }}</div>
            <div class="hint">Please check the remarks and resubmit</div>
          </div>
        </div>

        <div class="card">
          <div class="card-head-row">
            <div class="section-title" style="margin-bottom: 0;">My Claims</div>
          </div>

          <div class="filter-row" style="grid-template-columns: minmax(220px, 360px) auto; margin-bottom: 10px;">
            <input v-model="staffSearch" type="text" placeholder="Search Project / Category" />
            <select v-model="staffStatusFilter" style="width:155px">
              <option value="ALL">All Statuses</option>
              <option value="DRAFT">Draft</option>
              <option value="IN_PROGRESS">In Progress</option>
              <option value="KIV">KIV</option>
              <option value="PAID">Paid</option>
              <option value="REJECTED">Decline</option>
            </select>
          </div>

          <div style="overflow-x: auto;">
            <table class="claim-table">
              <thead>
                <tr>
                  
                  <th>Claim Date</th>
                  <th>Project</th>
                  <th>Expense Category</th>
                  <th>Net Amount</th>
                  <th>Status</th>
                  <th style="text-align: center;">ACTIONS</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="loading"><td colspan="6" class="empty-cell">Loading...</td></tr>
                <tr v-else-if="!staffDisplayedClaims.length">
                  <td colspan="6" class="empty-cell">No claims found. Click + New Claim to start.</td>
                </tr>
                <tr v-for="c in staffPaginatedClaims" :key="c.id" class="clickable" @click="openDetail(c.id)">
                
                <td>{{ formatDate(c.claim_date) }}</td>
                <td>{{ c.project_name }}</td>
                <td>{{ c.categories_summary }}</td>
                <td>RM {{ money(c.net_amount) }}</td>
                <td>
                 <span :class="statusPillClass(c.status)">{{ formatStatusLabel(c) }}</span>
                 <small v-if="formatStatusStage(c)" class="hint" style="display:block;margin-top:2px">
                 {{ formatStatusStage(c) }}
                 </small>
                  <div v-if="c.status === 'REJECTED' && c.rejection_remarks" class="reject-inline">
                    Decline Reason: {{ c.rejection_remarks }}
                  </div>
                  <div v-else-if="c.status === 'KIV' && c.rejection_remarks" style="font-size:11px;color:#92400e;margin-top:3px">
                    KIV Reason: {{ c.rejection_remarks }}
                  </div>
                </td>

                <td @click.stop style="text-align: center;">
  <div class="action-row" style="gap: 6px; justify-content: center;">
    <button v-if="canEdit(c)" class="icon-btn primary" title="Edit & Resubmit" @click="openEdit(c)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
    </button>
    <button v-else-if="isHR && canVerify(c)" class="icon-btn primary" :title="verifyLabel(c)" @click="openAction('VERIFY', c)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
    </button>
    <button v-else-if="canPay(c)" class="icon-btn success" title="Record Payment" @click="openAction('PAY', c)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
    </button>
    <button v-else class="icon-btn" title="View Details" @click="openDetail(c.id)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>
</td>


                </tr>
              </tbody>
            </table>
          </div>
          <div class="pagination-bar">
            <div class="hint">
              Showing {{ staffDisplayedClaims.length ? ((staffPage - 1) * PAGE_SIZE + 1) : 0 }}–{{ Math.min(staffPage * PAGE_SIZE, staffDisplayedClaims.length) }} of {{ staffDisplayedClaims.length }} claims
            </div>
            <div v-if="staffTotalPages > 1" class="pagination-controls">
              <button class="btn btn-sm" :disabled="staffPage <= 1" @click="staffPage--">‹ Prev</button>
              <span class="hint">Page {{ staffPage }} of {{ staffTotalPages }}</span>
              <button class="btn btn-sm" :disabled="staffPage >= staffTotalPages" @click="staffPage++">Next ›</button>
            </div>
          </div>
        </div>
      </template>
    </template>

    <!-- ================= FORM VIEW ================= -->
    <template v-else-if="viewMode === 'form'">
      <button class="btn btn-sm" style="margin-bottom: 8px;" @click="closeForm">← Back to My Claims</button>
      <div class="card">
        <h2 style="margin-bottom: 4px;">{{ editing ? 'Edit & Resubmit Claim' : 'New Claim Form' }}</h2>
        <p class="hint" style="margin-bottom: 12px;">
          <template v-if="editing">Editing {{ isHR ? editing.ref_no : editing.project_name + ' claim' }}. Update the details below and resubmit.</template>
          <template v-else>Fill in the claim details and attach a receipt for each item. Fields marked * are required.</template>
        </p>

        <div v-if="editing && editing.rejection_remarks" class="reject-banner" style="margin-bottom: 12px;">
          <strong>{{ editing.status === 'KIV' ? 'KIV Reason:' : 'Rejection Reason:' }}</strong> {{ editing.rejection_remarks }}
        </div>

        <div class="section-title">1 · Staff Information (Auto-filled from profile)</div>
        <div class="grid-3" style="margin-bottom: 16px;">
          <div>
            <label>Full Name</label>
            <input class="readonly-field" type="text" :value="employee.full_name || employee.name || currentUser.name" readonly />
          </div>
          <div>
            <label>Designation</label>
            <input class="readonly-field" type="text" :value="designation" readonly />
          </div>
          <div>
            <label>Department</label>
            <input class="readonly-field" type="text" :value="department" readonly />
          </div>
        </div>

        <div class="section-title">2 · Claim Information</div>
        <div class="grid-3" style="margin-bottom: 16px;">
          <div>
            <label>Claim Date *</label>
            <input v-model="form.claim_date" type="date" :class="{ 'readonly-field': true }" readonly />
            <div class="hint">{{ editing ? 'Original claim date' : 'Auto: the date the claim is submitted' }}</div>
          </div>
          <div>
            <label>Claim Type *</label>
            <select v-model="form.claim_type">
              <option value="PETTY_CASH">Petty Cash</option>
              <option value="MEMO_PKN_KEDAH">Memo/Claim PKN, Kedah</option>
              <option value="OTHER">Other Claims</option>
            </select>
          </div>
          <div>
            <label>Project Name *</label>
            <input v-model="form.project_name" type="text" list="project-options" placeholder="Select or type project" />
            <datalist id="project-options">
              <option v-for="p in projectOptions" :key="p" :value="p" />
            </datalist>
            <div class="hint">Select from the list, or type a new project name</div>
          </div>
        </div>

        <!-- Bank: HR enters manually; others auto-filled from profile -->
        <template v-if="isHR">
          <div class="section-title">3 · Bank Account for Payment</div>
          <p class="hint" style="margin-bottom: 8px;">
            HR bank details are not stored in the profile. Enter the account this claim should be paid to.
          </p>
          <div class="grid-2" style="margin-bottom: 16px;">
            <div>
              <label>Bank Name *</label>
              <select v-model="form.payment_bank_name">
                <option value="">Select bank</option>
                <option v-for="b in bankOptions" :key="b" :value="b">{{ b }}</option>
              </select>
            </div>
            <div>
              <label>Account Number *</label>
              <input v-model="form.payment_account_no" type="text" placeholder="e.g. 1234567890" />
            </div>
          </div>
        </template>
        <template v-else>
          <div class="section-title">3 · Bank Account for Payment (Auto-filled from profile)</div>
          <p class="hint" style="margin-bottom: 8px;">
            Payment will be made to the account in your profile. Contact HR to update your bank details.
          </p>
          <div class="grid-2" style="margin-bottom: 16px;">
            <div>
              <label>Bank Name</label>
              <input class="readonly-field" type="text" :value="bankName" readonly />
            </div>
            <div>
              <label>Account Number</label>
              <input class="readonly-field" type="text" :value="maskAccountNo(bankAccountNo)" readonly />
            </div>
          </div>
        </template>

        <div class="card-head-row">
          <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <div class="section-title" style="margin-bottom: 0;">4 · Expense Items *</div>
            <span v-if="isOverQuota" class="pill red" style="font-weight: 700;">
              ⚠ Over Quota ({{ form.pantry_site }} · +RM {{ overQuotaDiff }})
            </span>
          </div>
          <button type="button" class="btn btn-primary" @click="openAddItemModal">+ Add Claim</button>
        </div>

        <div style="overflow-x: auto; margin-top: 10px;">
          <div class="expense-table-wrap">
          <table class="claim-table">
            <thead>
              <tr>
                <th>NO</th>
                <th>DATE</th>
                <th>CATEGORY</th>
                <th>DESCRIPTION</th>
                <th>AMOUNT</th>
                <th>RECEIPT</th>
                <th style="text-align: center;">ACTION</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!form.items.length">
                <td colspan="7" class="empty-cell">No items added yet. Click <strong>+ Add Claim</strong> to add an expense.</td>
              </tr>
              <tr v-for="(item, idx) in form.items" :key="item.uid">
                <td>{{ idx + 1 }}</td>
                <td>{{ formatDate(item.item_date) }}</td>
                <td>{{ categoryLabel(item.expense_category) }}</td>
                <td style="white-space: normal;">
                  {{ String(item.description || '').replace(/\s*\[Unverified Receipt - Manual\]$/i, '') }}
                  <span v-if="item.expense_category === 'MEDICAL' && item.medical_store_name" class="hint" style="display: block;">
                    Clinic/Pharmacy: {{ item.medical_store_name }}
                  </span>
                </td>
                <td>{{ money(item.amount) }}</td>
                <td>
                  <span v-if="item.receipt" class="upload-btn upload-done" style="cursor: default; padding: 3px 8px; font-size: 11px;">
                    ✓ {{ item.receipt.name }}
                  </span>
                  <span v-else-if="item.existing_receipt_path" class="upload-btn upload-done" style="cursor: default; padding: 3px 8px; font-size: 11px;">
                    ✓ Uploaded
                  </span>
                  <span v-else class="hint">-</span>
                </td>
                <td style="text-align: center;">
                  <div class="action-row" style="justify-content: center;">
                    <button type="button" class="icon-btn primary" title="Edit item" @click="openEditItemModal(idx)">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    </button>
                    <button type="button" class="icon-btn danger" title="Delete item" @click="confirmDeleteItem(idx)">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
          </div>
        </div>

        <div class="totals-wrapper">
          <div class="totals-grid">
            <div class="totals-label">Total Amount (RM)</div>
            <div class="totals-val">{{ money(totalAmount) }}</div>

            <label class="totals-label" style="margin: 0;">Less: Advancement (RM)</label>
            <input
              v-model.number="form.advancement_amount"
              type="number"
              min="0"
              step="0.01"
              style="text-align: right;"
            />

            <div class="totals-label net-text">Net Amount (RM)</div>
            <div class="totals-val net-text net-val">{{ money(netAmount) }}</div>
          </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px;">
          <button class="btn" @click="closeForm">Cancel</button>
          <button v-if="!editing || editing.status === 'DRAFT'" class="btn" @click="submitClaim(false, true)">
            Save as Draft
          </button>
          <button class="btn btn-primary" @click="submitClaim(isOverQuota, false)">
            {{ editing ? 'Resubmit Claim' : 'Submit Claim' }}
          </button>
        </div>
      </div>
    </template>

    <!-- ================= DETAIL VIEW ================= -->
    <template v-else-if="viewMode === 'detail' && selectedDetail">
      <div class="page-head no-print">
        <button class="btn btn-sm" @click="viewMode = 'list'">{{ backButtonLabel }}</button>
        <div class="action-row">
          <button v-if="canEdit(selectedDetail.claim)" class="btn btn-primary" @click="openEdit(selectedDetail.claim)">
            Edit &amp; Resubmit
          </button>
          <template v-if="canManagerAct(selectedDetail.claim)">
            <button class="btn btn-primary" @click="openAction('APPROVE', selectedDetail.claim)">Approve</button>
            <button class="btn btn-danger" @click="openAction('REJECT', selectedDetail.claim)">Decline</button>
          </template>
          <template v-if="canVerify(selectedDetail.claim)">
            <button v-if="!isOwn(selectedDetail.claim)" class="btn btn-danger" @click="openAction('REJECT', selectedDetail.claim)">Decline</button>
            <button v-if="canKiv(selectedDetail.claim)" class="btn" @click="openAction('KIV', selectedDetail.claim)">KIV</button>
            <button class="btn btn-primary" @click="openAction('VERIFY', selectedDetail.claim)">{{ verifyLabel(selectedDetail.claim) }}</button>
          </template>
          <button v-if="canPay(selectedDetail.claim)" class="btn btn-primary" @click="openAction('PAY', selectedDetail.claim)">
            Record Payment
          </button>
          <button class="btn" @click="printClaim">🖨 Print</button>
        </div>
      </div>

      <div
        v-if="(canManagerAct(selectedDetail.claim) || canVerify(selectedDetail.claim)) && (Number(selectedDetail.claim.is_over_quota) === 1 || selectedDetail.logs.some(l => String(l.remarks || '').toLowerCase().includes('over quota')))"
        class="warn-box no-print"
        style="margin-bottom: 12px; display: flex; align-items: center; justify-content: space-between; gap: 10px;"
      >
        <div>
          <strong>⚠ Over Quota Claim ({{ selectedDetail.claim.pantry_site || 'Pantry' }}):</strong>
          This pantry claim exceeds the monthly site budget limit. Please review before approving.
        </div>
        <span class="pill red" style="font-weight: 700;">Over Quota</span>
      </div>

      <!-- KEPALA SURAT RASMI (HANYA MUNCUL SEMASA CETAK) -->
      <div class="print-only company-letterhead" id="voucher-letterhead">
        <div class="lh-top">
          <div class="lh-brand">
            <img src="/logo.png" alt="2en Apps" class="lh-logo" onerror="this.style.display='none'" />
            <div>
              <div class="lh-company">2EN APPS SDN BHD <span class="lh-reg">(943489-T)</span></div>
              <div class="lh-addr">
                F-2-6, Blok F, Jalan GC 3, Glomac Cyberjaya, 63000 Cyberjaya, Selangor<br />
                +603-8322 8220 &nbsp;|&nbsp; www.2enapps.my / pr@2enapps.my
              </div>
            </div>
          </div>
          <div class="lh-doc-box">
            <div class="voucher-title">CLAIM FORM</div>
            <div class="voucher-sub">
              Project: {{ selectedDetail.claim.project_name }}
              <span v-if="isHR && selectedDetail.claim.ref_no"> · {{ selectedDetail.claim.ref_no }}</span>
            </div>
          </div>
        </div>
      </div>

      <div class="detail-layout">
        <!-- LEFT: Form Information -->
        <div class="card">
          <div class="card-head-row no-print">
            <div>
              <h2 style="margin-bottom: 2px;">
                {{ isHR ? selectedDetail.claim.ref_no : formatClaimType(selectedDetail.claim.claim_type) + ' — ' + selectedDetail.claim.project_name }}
                <span :class="statusPillClass(selectedDetail.claim.status)" style="margin-left: 8px;">
                  {{ formatStatusLabel(selectedDetail.claim) }}
                </span>
                <span
                  v-if="isClaimOverQuota(selectedDetail.claim)"
                  class="pill red"
                  style="margin-left: 6px; font-weight: 700;"
                >
                  Over Quota
                </span>
              </h2>
              <small v-if="formatStatusStage(selectedDetail.claim)" class="hint">
                {{ formatStatusStage(selectedDetail.claim) }}
              </small>
            </div>
            <span class="hint">Read only</span>
          </div>

          <div v-if="selectedDetail.claim.status === 'REJECTED' && selectedDetail.claim.rejection_remarks" class="reject-banner no-print" style="margin-bottom: 14px; border-radius: 8px;">
            <strong>Decline Reason:</strong> {{ selectedDetail.claim.rejection_remarks }}
          </div>
          <div v-else-if="selectedDetail.claim.status === 'KIV' && selectedDetail.claim.rejection_remarks" class="warn-box no-print" style="margin-bottom: 14px; border-radius: 8px;">
            <strong>KIV Reason:</strong> {{ selectedDetail.claim.rejection_remarks }}
          </div>

          <div class="detail-info-grid info-meta-grid" style="margin-bottom: 14px;">
            <div><label>Full Name</label>{{ selectedDetail.claim.employee_name }}</div>
            <div><label>Designation</label>{{ selectedDetail.claim.position_title || '-' }}</div>
            <div><label>Department</label>{{ selectedDetail.claim.department_name || '-' }}</div>
            <div><label>Claim Date</label>{{ formatDate(selectedDetail.claim.claim_date) }}</div>
            <div><label>Claim Type</label>{{ formatClaimType(selectedDetail.claim.claim_type) }}</div>
            <div><label>Project Name</label>{{ selectedDetail.claim.project_name }}</div>
          </div>

          <div class="expense-table-wrap">
            <table class="claim-table">
              <thead>
                <tr>
                  <th>NO</th>
                  <th>DATE</th>
                  <th>EXPENSE CATEGORY</th>
                  <th>DESCRIPTION</th>
                  <th>AMOUNT (RM)</th>
                  <th class="no-print">RECEIPT</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(it, idx) in selectedDetail.items" :key="it.id">
                  <td>{{ idx + 1 }}</td>
                  <td>{{ formatDate(it.item_date) }}</td>
                  <td>{{ categoryLabel(it.expense_category) }}</td>
                  <td style="white-space: normal;">
                    {{ String(it.description || '').replace(/\s*\[Unverified Receipt - Manual\]$/i, '') }}
                  </td>
                  <td>{{ money(it.amount) }}</td>
                  <td class="no-print">
                    <div style="display: flex; flex-direction: column; align-items: flex-start; gap: 2px;">
                      <a
                        v-if="it.receipt_path"
                        :href="API_BASE + '/storage/' + it.receipt_path"
                        target="_blank"
                        class="ref-link"
                      >View</a>
                      <span v-else class="hint">-</span>
                      <span
                        v-if="String(it.description || '').includes('[Unverified Receipt - Manual]')"
                        style="font-size: 10.5px; color: #b45309; font-weight: 600;"
                        title="OCR could not verify this receipt automatically. Please inspect manually."
                      >
                        Manual entry
                      </span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="totals-wrapper">
              <div class="totals-grid">
                <div class="totals-label">Total Amount</div>
                <div class="totals-val">RM {{ money(selectedDetail.claim.total_amount) }}</div>
                <div class="totals-label">Less: Advancement</div>
                <div class="totals-val">RM {{ money(selectedDetail.claim.advancement_amount) }}</div>
                <div class="totals-label net-text">Net Amount</div>
                <div class="totals-val net-text net-val">RM {{ money(selectedDetail.claim.net_amount) }}</div>
                <template v-if="detailAdjustmentDiff < -0.009">
                  <div class="totals-label">Adjustment / Deducted</div>
                  <div class="totals-val" style="color:#b42318">-RM {{ money(Math.abs(detailAdjustmentDiff)) }}</div>
                  <div class="totals-label net-text">Approved Payable</div>
                  <div class="totals-val net-text">RM {{ money(selectedDetail.claim.approved_amount) }}</div>
                </template>
              </div>
            </div>
        </div>


        <!-- RIGHT: Verification & Payment + Tracking history -->
        <div style="display: flex; flex-direction: column; gap: 14px;">
          <div v-if="canSeePayment" class="card no-print">
            <div class="card-head-row">
              <div class="section-title" style="margin-bottom: 0;">Verification & Payment</div>
              <span class="hint">Filled in by HR</span>
            </div>

            <div class="approved-highlight" style="margin-bottom: 10px;">
              <label>Approved Amount</label>
              <strong>
                {{ selectedDetail.claim.approved_amount != null ? 'RM ' + money(selectedDetail.claim.approved_amount) : '-' }}
              </strong>
            </div>

            <div class="grid-2" style="margin-bottom: 10px;">
              <div>
                <label>Paid Amount</label>
                RM {{ money(selectedDetail.claim.paid_amount) }}
              </div>
              <div>
                <label>Balance</label>
                RM {{ money(selectedDetail.claim.balance_amount) }}
              </div>
            </div>

            <div v-if="selectedDetail.claim.payment_date" style="margin-bottom: 10px;">
              <label>Date of Payment</label>
              {{ formatDate(selectedDetail.claim.payment_date) }}
            </div>

            <div v-if="selectedDetail.claim.payment_reference" style="margin-bottom: 10px;">
              <label>Payment Reference</label>
              {{ selectedDetail.claim.payment_reference }}
            </div>

            <div v-if="selectedDetail.claim.payment_bank_name" style="margin-bottom: 10px;">
              <label>Paid to account</label>
               <strong>{{ formatBankName(selectedDetail.claim.payment_bank_name) }} · {{ maskAccountNo(selectedDetail.claim.payment_account_no) }}</strong>
            </div>

            <a
              v-if="selectedDetail.claim.payment_slip_path"
              class="btn btn-sm"
              :href="API_BASE + '/storage/' + selectedDetail.claim.payment_slip_path"
              target="_blank"
            >View Proof of Payment</a>
          </div>

                    <div class="card no-print">
            <strong>Tracking History</strong>
            <div style="margin-top:12px;display:flex;flex-direction:column;gap:12px;font-size:13px">
              <div
                v-for="(log, i) in selectedDetail.logs.filter(l => l.action_label !== 'SAVED_DRAFT')"
                :key="log.id || i"
                style="display:flex;gap:10px;align-items:flex-start"
              >
                <span class="timeline-dot">✓</span>
                <div>
                  <div><strong>{{ formatActionLabel(log.action_label) }}</strong></div>
                  <div>{{ log.actor_name }}</div>
                  <small class="hint">{{ formatDate(log.created_at) }}</small>
                  <div v-if="log.remarks && log.action_label !== 'REJECTED'"><small class="hint">Remarks: {{ log.remarks }}</small></div>
                </div>
              </div>
              <small v-if="!selectedDetail.logs.filter(l => l.action_label !== 'SAVED_DRAFT').length" class="hint">
                No submission history yet.
              </small>
            </div>
          </div>
      </div>

            </div>

      <!-- KOTAK TANDATANGAN BAUCAR RASMI (DI LUAR KOTAK UTAMA) -->
      <div class="print-only print-signatures">
        <div class="sig-box">
          <div class="sig-title">Prepared / Claimed By:</div>
          <div class="digital-stamp">Digitally Submitted</div>
          <div><strong>{{ selectedDetail.claim.employee_name }}</strong></div>
          <div class="hint">{{ selectedDetail.claim.position_title || '-' }} · {{ formatDate(selectedDetail.claim.claim_date) }}</div>
        </div>
        <div class="sig-box">
          <div class="sig-title">Verified / Approved By:</div>
          <div v-if="approverSignInfo.signed" class="digital-stamp">Digitally Approved</div>
          <div v-else class="sig-line"></div>
          <div><strong>{{ approverSignInfo.name }}</strong></div>
          <div class="hint">{{ approverSignInfo.role }} · {{ approverSignInfo.date }}</div>
        </div>
        <div class="sig-box">
          <div class="sig-title">Payment / Disbursement:</div>
          <div v-if="paidSignInfo.signed" class="digital-stamp green">Paid &amp; Verified</div>
          <div v-else class="sig-line"></div>
          <div><strong>{{ paidSignInfo.signed ? selectedDetail.claim.employee_name : 'Pending Payment' }}</strong></div>
          <div class="hint">
            <template v-if="paidSignInfo.signed">Ref: {{ paidSignInfo.ref }} · {{ paidSignInfo.date }}</template>
            <template v-else>HR Finance</template>
          </div>
        </div>
      </div>
    </template>

    <!-- ================= ACTION MODAL ================= -->
    <div v-if="actionModal.open" class="modal-overlay" @click.self="actionModal.open = false">
      <div class="modal-box">
        <h3 style="margin-bottom: 2px;">{{ modalTitle(actionModal.type, actionModal.claim) }}</h3>
        <p class="hint" style="margin-bottom: 12px;">
          {{ actionModal.claim.ref_no }} — {{ actionModal.claim.employee_name }}
        </p>

        <div v-if="actionModal.type === 'VERIFY'" style="margin-bottom: 10px;">
          <label>Approved Amount (RM) * (Max: RM {{ money(actionModal.claim.net_amount) }})</label>
          <input v-model="actionModal.approved_amount" type="number" min="0" step="0.01" />
          <div v-if="modalAdjustmentDiff < -0.009" class="hint" style="color:#b42318">
            Adjustment: -RM {{ money(Math.abs(modalAdjustmentDiff)) }}
          </div>
        </div>

        <template v-if="actionModal.type === 'PAY'">
          <div v-if="ocrSlipMismatchWarning" class="warn-box" style="margin-top: 0; margin-bottom: 10px;">
            ⚠ {{ ocrSlipMismatchWarning }}
          </div>
          <div style="margin-bottom: 10px;">
            <label>Paid Amount (RM) * (Max Balance: RM {{ money(actionModal.claim.balance_amount ?? (actionModal.claim.approved_amount ?? actionModal.claim.net_amount)) }})</label>
            <input
              v-model="actionModal.paid_amount"
              type="number"
              min="0.01"
              :max="actionModal.claim.balance_amount ?? (actionModal.claim.approved_amount ?? actionModal.claim.net_amount)"
              step="0.01"
            />
          </div>
          <div style="margin-bottom: 10px;">
            <label>Date of Payment *</label>
            <input v-model="actionModal.payment_date" type="date" />
          </div>
          <div style="margin-bottom: 10px;">
            <label>Payment Reference * (e.g. OH 261105)</label>
            <input v-model="actionModal.payment_reference" type="text" />
          </div>
          <div style="margin-bottom: 10px;">
            <label>Upload Bank Payment Slip (PDF/JPG)</label>
            <label
              class="dropzone-box"
              :class="{ dragging: slipDragging, 'has-file': actionModal.payment_slip }"
              @dragover.prevent="slipDragging = true"
              @dragleave.prevent="slipDragging = false"
              @drop.prevent="onSlipDrop"
            >
              <input type="file" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,application/pdf" hidden @change="onSlipChange" />
              <div v-if="scanningSlip" style="font-weight: 600; color: #1d4ed8;">
                ⏳ Scanning payment slip with OCR...
              </div>
              <div v-else-if="actionModal.payment_slip" style="display: flex; align-items: center; justify-content: center; gap: 10px; text-align: left;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" style="width: 24px; height: 24px; color: #16a34a; flex-shrink: 0;" stroke-width="2">
                  <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                  <polyline points="14 2 14 8 20 8"/>
                  <polyline points="9 15 11 17 15 13"/>
                </svg>
                <div>
                  <div style="font-weight: 700; color: #15803d; font-size: 13px;">{{ actionModal.payment_slip.name }}</div>
                  <div class="hint">{{ (actionModal.payment_slip.size / 1024).toFixed(0) }} KB · Click or drag a new file to replace</div>
                </div>
              </div>
              <div v-else style="color: #1e293b; font-size: 13.5px; line-height: 1.55;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" style="width: 30px; height: 30px; color: #2563eb; margin: 0 auto 6px; display: block;" stroke-width="1.8">
                  <path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/>
                  <path d="M12 13v6"/>
                  <path d="m9.5 15.5 2.5-2.5 2.5 2.5"/>
                </svg>
                <strong style="font-weight: 700;">Drag and drop payment slip to upload</strong><br />
                <span style="font-size: 12px; color: #475569;">
                  or, <span style="text-decoration: underline; color: #1d4ed8; font-weight: 600;">click to browse</span> (JPEG, PNG, PDF · max 5MB)
                </span>
              </div>
            </label>
          </div>
        </template>

        <div v-else style="margin-bottom: 10px;">
          <label>{{ remarksLabel(actionModal.type, actionModal.claim) }}</label>
          <textarea v-model="actionModal.remarks" rows="3"></textarea>
        </div>

          <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px">
          <button class="btn" @click="actionModal.open = false">Cancel</button>
          <button
            class="btn"
            :class="actionModal.type === 'REJECT' ? 'btn-danger' : 'btn-primary'"
            @click="submitAction"
          >
            {{ actionModal.type === 'REJECT' ? 'Decline claim' : (actionModal.type === 'KIV' ? 'Save KIV' : (actionModal.type === 'PAY' ? 'Record payment' : 'Approve claim')) }}
          </button>
        </div>

      </div>
    </div>
  
  <!-- MODAL TAMBAH / EDIT EXPENSE ITEM -->
    <div v-if="itemModal.open" class="modal-overlay" @click.self="itemModal.open = false">
      <div class="modal-box" style="max-width: 480px; padding: 22px;">
        <div class="card-head-row" style="margin-bottom: 14px;">
          <h3 style="margin: 0; font-size: 18px;">Claim</h3>
          <button type="button" class="icon-btn" title="Close" @click="itemModal.open = false">✕</button>
        </div>

        <div style="margin-bottom: 12px; max-width: 210px;">
          <label>Date *</label>
          <input v-model="itemModal.data.item_date" type="date" />
        </div>

        <div style="margin-bottom: 12px;">
          <label>Receipt</label>
          <label
            class="dropzone-box"
            :class="{ dragging: itemModal.dragging, 'has-file': itemModal.data.receipt || itemModal.data.existing_receipt_path }"
            @dragover.prevent="itemModal.dragging = true"
            @dragleave.prevent="itemModal.dragging = false"
            @drop.prevent="onModalReceiptDrop"
          >
            <input type="file" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,application/pdf" hidden @change="onModalReceiptChange" />
            <div v-if="scanningReceipt" style="font-weight: 600; color: #1d4ed8;">
              ⏳ Scanning receipt with OCR...
            </div>
            <div v-else-if="itemModal.data.receipt" style="display: flex; align-items: center; justify-content: center; gap: 10px; text-align: left;">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" style="width: 24px; height: 24px; color: #16a34a; flex-shrink: 0;" stroke-width="2">
                  <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                  <polyline points="14 2 14 8 20 8"/>
                  <polyline points="9 15 11 17 15 13"/>
                </svg>
              <div>
                <div style="font-weight: 700; color: #15803d; font-size: 13px;">{{ itemModal.data.receipt.name }}</div>
                <div class="hint">{{ (itemModal.data.receipt.size / 1024).toFixed(0) }} KB · Click or drag a new file to replace</div>
              </div>
            </div>
            <div v-else-if="itemModal.data.existing_receipt_path" style="display: flex; align-items: center; justify-content: center; gap: 10px; text-align: left;">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" style="width: 24px; height: 24px; color: #16a34a; flex-shrink: 0;" stroke-width="2">
                  <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                  <polyline points="14 2 14 8 20 8"/>
                  <polyline points="9 15 11 17 15 13"/>
                </svg>
              <div>
                <div style="font-weight: 700; color: #15803d; font-size: 13px;">Existing receipt attached</div>
                <div class="hint">Click or drag a new file to replace</div>
              </div>
            </div>
            <div v-else style="color: #1e293b; font-size: 13.5px; line-height: 1.55;">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" style="width: 30px; height: 30px; color: #2563eb; margin: 0 auto 6px; display: block;" stroke-width="1.8">
                  <path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/>
                  <path d="M12 13v6"/>
                  <path d="m9.5 15.5 2.5-2.5 2.5 2.5"/>
                </svg>
              <strong style="font-weight: 700;">Drag and drop receipt to upload</strong><br />
              <span style="font-size: 12px; color: #475569;">
                or, <span style="text-decoration: underline; color: #1d4ed8; font-weight: 600;">click to browse</span> (JPEG, PNG, PDF · max 5MB)
              </span>
            </div>
          </label>
        </div>

        <div v-if="ocrDuplicateWarning" class="warn-box" style="margin-top: 0; margin-bottom: 12px;">
          ⚠ {{ ocrDuplicateWarning }}
        </div>

        <div class="grid-2" style="margin-bottom: 12px;">
          <div>
            <label>Expense Category *</label>
            <select v-model="itemModal.data.expense_category">
              <option value="">Select</option>
              <option v-for="c in expenseCategories" :key="c.value" :value="c.value">{{ c.label }}</option>
            </select>
          </div>
          <div>
            <label>Amount (RM) *</label>
            <input v-model="itemModal.data.amount" type="number" min="0" step="0.01" placeholder="0.00" />
          </div>
        </div>

        <div v-if="itemModal.data.expense_category === 'PANTRY'" class="pantry-quota-box" :class="{ 'over-quota-box': isModalOverQuota }" style="margin-bottom: 12px;">
          <div style="margin-bottom: 8px;">
            <label>Pantry Site *</label>
            <select v-model="form.pantry_site">
              <option value="HQ">HQ (Limit RM300/month)</option>
              <option value="SPRM">SPRM (Limit RM50/month)</option>
              <option value="PKN KEDAH">PKN Kedah (Limit RM50/month)</option>
              <option value="JPS">JPS (Limit RM100/month)</option>
            </select>
          </div>
          <template v-if="pantryQuota.has_limit">
            <div style="font-size: 12px; margin-bottom: 5px;">
              <strong>Balance ({{ pantryQuota.site }} - {{ pantryQuota.month_year }}):</strong>
              RM {{ Number(pantryQuota.remaining_balance).toFixed(2) }} of RM {{ Number(pantryQuota.monthly_limit).toFixed(2) }}
            </div>
            <div class="quota-bar-bg">
              <div
                class="quota-bar-fill"
                :style="{ width: modalQuotaPercent + '%', background: isModalOverQuota ? '#e11d48' : '#2563eb' }"
              ></div>
            </div>
            <div class="hint" style="margin-top: 4px;">
              RM {{ Number(pantryQuota.used_amount).toFixed(2) }} used · Total pantry in claim: RM {{ modalPantryTotal.toFixed(2) }}
            </div>
          </template>
          <div v-if="isModalOverQuota" style="margin-top: 6px; font-size: 12px; font-weight: 700; color: #be123c;">
            ⚠ Exceeds pantry quota ({{ form.pantry_site }}) by RM {{ modalOverQuotaDiff }} (will be submitted as Over Quota).
          </div>
        </div>

        

        <div v-if="itemModal.data.expense_category === 'MEDICAL'" style="margin-bottom: 12px;">
          <label>Clinic / Pharmacy / Store *</label>
          <input v-model="itemModal.data.medical_store_name" type="text" placeholder="Enter clinic or pharmacy name" />
        </div>

        <div style="margin-bottom: 16px;">
          <label>Description / Details *</label>
          <textarea v-model="itemModal.data.description" rows="3" placeholder="Item description"></textarea>
        </div>

        <div style="display: flex; justify-content: flex-end;">
          <button type="button" class="btn btn-primary" style="padding: 8px 22px;" @click="saveItemModal">Save</button>
        </div>
      </div>
    </div>

    <!-- MODAL PENGESAHAN PADAM ITEM -->
    <div v-if="deleteItemModal.open" class="modal-overlay" @click.self="deleteItemModal.open = false">
      <div class="modal-box" style="max-width: 380px; padding: 22px;">
        <h3 style="margin: 0 0 8px; font-size: 18px;">Delete item?</h3>
        <p style="margin: 0 0 20px; color: #334155; font-size: 13.5px;">
          Are you sure you want to delete this item?
        </p>
        <div style="display: flex; justify-content: flex-end; gap: 10px;">
          <button type="button" class="btn" style="padding: 8px 18px;" @click="deleteItemModal.open = false">Cancel</button>
          <button type="button" class="btn" style="background: #dc2626; color: #fff; border: none; padding: 8px 18px;" @click="executeDeleteItem">Delete</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
#voucher-letterhead {
  display: none !important;
}
input[type="text"],
input[type="date"],
input[type="month"],
input[type="number"],
select,
textarea {
  width: 100%;
  padding: 7px 10px;
  border: 1.5px solid #cbd5e1;
  border-radius: 7px;
  font-size: 13px;
  font-family: inherit;
  background-color: #ffffff;
  color: #1e293b;
  outline: none;
  transition: border-color 0.2s, box-shadow 0.2s;
  box-sizing: border-box;
}
input:focus,
select:focus,
textarea:focus {
  border-color: var(--royal-600, #1d4ed8);
  box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.12);
}
.readonly-field {
  background-color: #f1f5f9 !important;
  color: #334155 !important;
  border-color: #e2e8f0 !important;
  cursor: not-allowed;
}
label {
  display: block;
  margin-bottom: 4px;
  font-size: 12px;
  font-weight: 600;
  color: #475569;
}
.hint {
  color: #94a3b8;
  font-size: 11.5px;
}
.section-title {
  font-weight: 700;
  font-size: 14px;
  color: #0f172a;
  margin-bottom: 10px;
}
.btn-sm {
  padding: 5px 10px !important;
  font-size: 12px !important;
  line-height: 1.2 !important;
  border-radius: 6px !important;
  white-space: nowrap !important;
}
.btn.btn-danger {
  background-color: #ffffff !important;
  color: #dc2626 !important;
  border: 1.5px solid #fca5a5 !important;
}
.btn.btn-danger:hover {
  background-color: #fef2f2 !important;
  border-color: #dc2626 !important;
}
.page-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-bottom: 14px;
}
.page-head h2 {
  font-size: 20px;
}
.role-switch {
  display: flex;
  gap: 4px;
  background: #f1f5f9;
  padding: 3px;
  border-radius: 8px;
}
.single-tab-bar {
  display: inline-flex;
  gap: 6px;
  margin: 14px 14px 4px;
  padding: 4px;
  background: #f1f5f9;
  border-radius: 9px;
}
.tab-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: transparent;
  border: none;
  border-radius: 7px;
  padding: 7px 14px;
  font-size: 12.5px;
  font-weight: 600;
  color: #475569;
  cursor: pointer;
  transition: all 0.15s ease;
}
.tab-link:hover {
  color: #0f172a;
}
.tab-link.active {
  background: var(--royal-600, #1d4ed8);
  color: #ffffff;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12);
}
.count-badge {
  background: #fef3c7;
  color: #92400e;
  font-size: 11px;
  font-weight: 700;
  padding: 1px 7px;
  border-radius: 99px;
}
.tab-link.active .count-badge {
  background: rgba(255, 255, 255, 0.22);
  color: #ffffff;
}

.stat-grid-3 {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 12px;
}
.stat-grid-2 {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 12px;
}
.stat-top small {
  font-size: 12px;
  font-weight: 600;
  color: #64748b;
}
.stat-val {
  margin: 6px 0 2px;
  font-size: 20px;
  font-weight: 800;
}
.card-head-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-bottom: 10px;
}
.tab-row {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}
.filter-row {
  display: grid;
  grid-template-columns: minmax(180px, 2fr) 1fr 1fr;
  gap: 8px;
}
.action-row {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: nowrap;
}
.project-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
  gap: 10px;
}
.project-card {
  border: 1.5px solid #e2e8f0;
  border-radius: 8px;
  padding: 10px 12px;
  cursor: pointer;
  background: #f8fafc;
  font-size: 13px;
}
.project-card.active {
  border-color: var(--royal-600, #1d4ed8);
  background: #eff6ff;
}
.clickable {
  cursor: pointer;
}
.ref-link {
  color: var(--royal-700, #1d4ed8);
}
.empty-cell {
  text-align: center;
  padding: 20px !important;
  color: #94a3b8;
  font-size: 13px;
}
.grid-3 {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 12px;
}
.grid-2 {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 12px;
}

/* Detail view: 2 columns */
.detail-layout {
  display: grid;
  grid-template-columns: 1.85fr 1fr;
  gap: 16px;
  align-items: start;
}
.info-meta-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 10px 14px;
  font-size: 13px;
}
.approved-highlight {
  background: #f0fdf4;
  border: 1px solid #bbf7d0;
  border-radius: 8px;
  padding: 10px 12px;
}
.timeline-dot {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 20px;
  height: 20px;
  border-radius: 99px;
  background: #16a34a;
  color: #ffffff;
  font-size: 11px;
  font-weight: 700;
  flex-shrink: 0;
  margin-top: 2px;
}
.receipt-viewer-grid {
  display: grid;
  grid-template-columns: 160px 1fr;
  gap: 12px;
}
.receipt-thumbs {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.thumb-btn {
  text-align: left;
  padding: 8px 10px;
  border: 1.5px solid #e2e8f0;
  border-radius: 7px;
  background: #f8fafc;
  font-size: 12px;
  cursor: pointer;
}
.thumb-btn.active {
  border-color: var(--royal-600, #1d4ed8);
  background: #eff6ff;
  font-weight: 600;
}
.receipt-preview-box {
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #f8fafc;
  padding: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 220px;
}
@media (max-width: 900px) {
  .detail-layout,
  .receipt-viewer-grid,
  .info-meta-grid,
  .grid-3,
  .grid-2,
  .stat-grid-3,
  .stat-grid-2,
  .filter-row {
    grid-template-columns: 1fr;
  }
}
@page {
  size: A4 portrait;
  margin: 0;
}

.company-letterhead,
.company-letterhead.print-only {
  display: none !important;
}

@media print {
  #voucher-letterhead {
    display: block !important;
    border-bottom: 2.5px solid #1e293b;
    padding-bottom: 12px;
    margin-bottom: 16px;
  }
  .claim-view { padding: 14mm 16mm !important; box-sizing: border-box !important; width: 100% !important; }
  .btn,
  .page-head,
  .receipt-thumbs {
    display: none !important;
  }
}

.claim-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 12.5px;
}
.claim-table th,
.claim-table td {
  padding: 9px 10px;
  text-align: left;
  border-bottom: 1px solid #e2e8f0;
  vertical-align: middle;
  white-space: nowrap;
}
.claim-table th {
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #64748b;
  font-weight: 700;
  background: #f8fafc;
}
.claim-table tbody tr.clickable:hover {
  background: #f8fafc;
}
.pill {
  font-size: 11px !important;
  padding: 3px 8px !important;
  white-space: nowrap !important;
}
.pill.red {
  background: #fde8e8;
  color: #b42318;
}
.reject-inline {
  font-size: 11px;
  color: #b42318;
  margin-top: 3px;
  white-space: normal;
  max-width: 220px;
}
.upload-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 6px 12px;
  border: 1.5px solid #cbd5e1;
  border-radius: 7px;
  background: #ffffff;
  color: #1e293b;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  margin: 0;
  white-space: nowrap;
  max-width: 190px;
}
.upload-btn:hover {
  background: #f8fafc;
  border-color: var(--royal-600, #1d4ed8);
}
.upload-btn.upload-done {
  border-color: #16a34a;
  background: #f0fdf4;
  color: #15803d;
}
.file-name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.trash-btn {
  background: transparent;
  border: none;
  color: #94a3b8;
  font-size: 15px;
  cursor: pointer;
  padding: 4px;
}
.trash-btn:hover {
  color: #dc2626;
}
.totals-wrapper {
  display: flex;
  justify-content: flex-end;
  margin-top: 14px;
  padding-top: 12px;
  border-top: 1px solid #e2e8f0;
}
.totals-grid {
  display: grid;
  grid-template-columns: 150px 120px;
  align-items: center;
  gap: 8px 14px;
}
.totals-label {
  text-align: right;
  font-size: 13px;
  color: #475569;
}
.totals-val {
  text-align: right;
  font-size: 13.5px;
  color: #1e293b;
}
.net-text {
  font-weight: 700;
  color: #0f172a;
  font-size: 14px;
}
.net-val {
  font-size: 16px;
  color: var(--royal-700, #1d4ed8);
}
.pantry-quota-box {
  background: #f0f5ff;
  border: 1px solid #c6d8ff;
  border-radius: 8px;
  padding: 10px 12px;
  margin-bottom: 12px;
  font-size: 12.5px;
}
.quota-bar-bg {
  width: 100%;
  height: 7px;
  background: #dbeafe;
  border-radius: 99px;
  overflow: hidden;
}
.quota-bar-fill {
  height: 100%;
  transition: width 0.25s ease;
}
.pantry-quota-box.over-quota-box {
  background: #f8fafc;
  border-color: #fca5a5;
}
.warn-box {
  margin-top: 10px;
  padding: 9px 12px;
  border-radius: 6px;
  background: #fff1f2;
  border: 1px solid #fecdd3;
  border-left: 4px solid #e11d48;
  color: #881337;
  font-weight: 500;
  font-size: 12.5px;
}

.reject-banner {
  padding: 10px 14px;
  border-radius: 8px;
  background: #fef2f2;
  border: 1px solid #fca5a5;
  color: #991b1b;
  font-size: 13px;
}
.notif-dropdown {
  position: fixed;
  top: 64px;
  right: 20px;
  width: 340px;
  max-height: calc(100vh - 90px);
  overflow-y: auto;
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 12px;
  box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14);
  z-index: 1000;
  padding: 14px;
}

.notif-item {
  padding: 8px;
  border-bottom: 1px solid #f1f5f9;
  cursor: pointer;
  font-size: 12.5px;
}
.notif-item:hover {
  background: #f8fafc;
}
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  padding: 16px;
}
.modal-box {
  background: #fff;
  border-radius: 12px;
  padding: 18px;
  width: 100%;
  max-width: 440px;
  max-height: 90vh;
  overflow-y: auto;
}

@media print {
  :global(aside),
  :global(nav),
  :global(header),
  :global(.sidebar),
  :global(.topbar),
  .no-print {
    display: none !important;
  }
  :global(body),
  :global(main),
  :global(.app-shell),
  :global(.main-content) {
    margin: 0 !important;
    padding: 0 !important;
    width: 100% !important;
    max-width: 100% !important;
    background: #ffffff !important;
  }
  .detail-layout {
    grid-template-columns: 1fr !important;
  }
  .card {
    box-shadow: none !important;
    border: 1px solid #cbd5e1 !important;
    break-inside: avoid;
  }
}
.icon-btn {
  width: 32px;
  height: 32px;
  padding: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 7px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  cursor: pointer;
  transition: all 0.15s ease;
  flex-shrink: 0;
}
.icon-btn:hover {
  background: #f1f5f9;
  border-color: #94a3b8;
  color: #0f172a;
}
.icon-btn.primary {
  background: #eff6ff;
  border-color: #bfdbfe;
  color: #1d4ed8;
}
.icon-btn.primary:hover {
  background: #dbeafe;
}
.icon-btn.success {
  background: #f0fdf4;
  border-color: #bbf7d0;
  color: #15803d;
}
.icon-btn.success:hover {
  background: #dcfce7;
}
.icon-btn.danger {
  background: #fef2f2;
  border-color: #fecaca;
  color: #dc2626;
}
.icon-btn.danger:hover {
  background: #fee2e2;
}
.icon-btn svg {
  width: 15px;
  height: 15px;
  stroke-width: 2;
}

.table-link-btn {
  background: transparent;
  border: none;
  padding: 4px 8px;
  font-size: 12.5px;
  font-weight: 600;
  color: #64748b;
  cursor: pointer;
}
.table-link-btn:hover {
  color: #0f172a;
  text-decoration: underline;
}
.table-link-btn.primary {
  color: #1d4ed8;
}

.print-only,
.print-voucher-header,
.company-letterhead {
  display: none !important;
}

@media print {
  .no-print {
    display: none !important;
  }
  .print-only {
    display: block !important;
  }
  .detail-info-grid {
    display: grid !important;
    grid-template-columns: repeat(3, 1fr) !important;
    gap: 10px 18px !important;
    border: 1px solid #cbd5e1;
    padding: 12px 14px;
    border-radius: 6px;
    margin-bottom: 14px;
  }
  .print-signatures.print-only {
    display: grid !important;
    grid-template-columns: repeat(3, 1fr);
    gap: 28px;
    margin-top: 32px;
    padding: 0 8px;
    page-break-inside: avoid;
  }
  .sig-box {
    font-size: 11.5px;
    color: #0f172a;
    text-align: center !important;
    display: flex;
    flex-direction: column;
    align-items: center;
  }
  .sig-title {
    color: #475569;
    margin-bottom: 12px;
    font-weight: 600;
  }
  .sig-line {
    width: 82%;
    border-bottom: 1px solid #334155;
    margin: 28px auto 6px;
  }
}

  /* Kepala baucar rasmi di bahagian paling atas kertas */
  .company-letterhead,
  .company-letterhead.print-only {
    display: block !important;
    border-bottom: 2.5px solid #1e293b;
    padding-bottom: 12px;
    margin-bottom: 16px;
  }
  .lh-top {
    display: flex !important;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
  }
  .lh-brand {
    display: flex !important;
    align-items: center;
    gap: 12px;
  }
  .lh-logo {
    width: 48px;
    height: 48px;
    object-fit: contain;
    border-radius: 8px;
  }
  .lh-company {
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: 0.02em;
  }
  .lh-reg {
    font-size: 11px;
    font-weight: 600;
    color: #475569;
  }
  .lh-addr {
    font-size: 10.5px;
    line-height: 1.45;
    color: #475569;
    margin-top: 2px;
  }
  .lh-doc-box {
    text-align: right;
  }
  .voucher-title {
    font-size: 16px;
    font-weight: 800;
    letter-spacing: 0.04em;
    color: #0f172a;
  }
  .voucher-sub {
    font-size: 12px;
    font-weight: 600;
    color: #334155;
  }

  /* Label (FULL NAME, DESIGNATION) = Bold | Nilai (Aina Binti Rahman) = Normal */
  .detail-info-grid > div {
    font-size: 12.5px;
    font-weight: 400;
    color: #1e293b;
  }
  .detail-info-grid label {
    display: block;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #0f172a;
    margin-bottom: 2px;
  }




.expense-table-wrap {
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  overflow: hidden;
}
.dropzone-box {
  display: flex;
  align-items: center;
  justify-content: center;
  text-align: center;
  min-height: 96px;
  padding: 16px;
  border: 1.5px dashed #94a3b8;
  border-radius: 10px;
  background: #f8fafc;
  cursor: pointer;
  transition: all 0.15s ease;
}
.dropzone-box:hover,
.dropzone-box.dragging {
  border-color: #1d4ed8;
  background: #eff6ff;
}
.dropzone-box.has-file {
  border-color: #16a34a;
  background: #f0fdf4;
}

.table-scroll {
  width: 100%;
  overflow-x: auto;
}
.hr-compact-table th,
.hr-compact-table td {
  padding: 7px 6px;
  font-size: 11.5px;
}
.hr-compact-table th {
  font-size: 10px;
}
.pagination-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-top: 10px;
  flex-wrap: wrap;
}
.pagination-controls {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}
.pagination-controls .btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
</style>