<script setup>
import { computed, reactive, ref, watch } from 'vue';
import DatePicker from './DatePicker.vue';
import { errorMessage } from '../api';
import { holidays, me, notify, setScreen, state, submitLeave } from '../store';
import { formatDate, LEAVE_TYPES, sessionOptions, todayISO, typeMeta, workingDays } from '../utils';

const form = reactive({
    type: 'AL',
    start: '',
    end: '',
    ss: 'FULL',
    es: 'FULL',
    reason: '',
    handover: '',
    waived: false,
});

const file = ref(null);
const fileInput = ref(null);
const saving = ref(false);
const editingId = ref('');

const substituteTypes = ['AL', 'RL', 'UL', 'PL', 'ML'];
const requiresSubstitute = computed(() => substituteTypes.includes(form.type) && !form.waived);
const selectedType = computed(() => typeMeta(form.type));
const balance = computed(() => Number(me.value?.balance_json?.[form.type] ?? 0));
const people = computed(() => state.bundle.people.filter((person) => person.id !== me.value?.id));
const validRange = computed(() => Boolean(form.start && form.end && form.start <= form.end));

const workingDayCount = computed(() => validRange.value ? workingDays(form.start, form.end, holidays.value) : 0);
const days = computed(() => {
    if (!validRange.value) return 0;
    let value = workingDayCount.value;
    if (form.start === form.end) {
        if ((form.ss === 'AM' && form.es === 'AM') || (form.ss === 'PM' && form.es === 'PM')) value = 0.5;
    } else {
        if (form.ss === 'AM') value -= 0.5;
        if (form.es === 'PM') value -= 0.5;
    }
    return Math.max(0.5, value);
});

const overBalance = computed(() => days.value > balance.value);
const handoverName = computed(() => people.value.find((person) => person.staff_id === form.handover)?.full_name || '');
const canSubmit = computed(() => validRange.value && days.value > 0 && Boolean(form.reason.trim()) && (!requiresSubstitute.value || Boolean(form.handover) || form.waived));

watch(() => state.editingRequest, (request) => {
    if (!request) return;
    editingId.value = request.id;
    form.type = request.type;
    form.start = request.start;
    form.end = request.end;
    form.ss = request.ss || 'FULL';
    form.es = request.es || 'FULL';
    form.reason = request.reason;
    form.handover = people.value.find((person) => person.full_name === request.handover)?.staff_id || '';
    form.waived = Boolean(request.waived);
    file.value = null;
}, { immediate: true });

function resetForm() {
    editingId.value = '';
    form.type = 'AL';
    form.start = '';
    form.end = '';
    form.ss = 'FULL';
    form.es = 'FULL';
    form.reason = '';
    form.handover = '';
    form.waived = false;
    file.value = null;
    if (fileInput.value) fileInput.value.value = '';
}

async function save(draft = false) {
    if (!canSubmit.value && !draft) {
        notify('Complete the required fields before submitting.', 'warning');
        return;
    }
    saving.value = true;
    try {
        const payload = {
            type: form.type,
            start: form.start,
            end: form.end,
            start_session: form.ss,
            end_session: form.es,
            reason: form.reason,
            handover: handoverName.value,
            waived: form.waived,
            carry_days: 0,
            carry_year: null,
            save_draft: draft,
            edit_id: editingId.value,
        };
        if (file.value) payload.file = file.value;
        await submitLeave(payload);
        resetForm();
        setScreen('requests');
    } catch (error) {
        notify(errorMessage(error, 'Unable to save leave request.'), 'danger');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div>
        <div class="view-header">
            <div>
                <div class="eyebrow">Leave</div>
                <h1>{{ editingId ? 'Edit leave request' : 'Apply leave' }}</h1>
                <p>Working days exclude weekends and gazetted public holidays.</p>
            </div>
            <div class="header-actions">
                <button class="btn" type="button" @click="setScreen('requests')">Back to requests</button>
            </div>
        </div>

        <div class="grid grid-23">
            <div class="grid" style="gap: 16px">
                <section class="card">
                    <div class="card-head"><div><strong>1 · Choose leave type</strong><p>Select the entitlement you are applying for</p></div><span class="chip">{{ selectedType.code }}</span></div>
                    <div class="card-body type-grid">
                        <button v-for="type in LEAVE_TYPES" :key="type.code" type="button" class="type-card" :class="{ active: form.type === type.code }" @click="form.type = type.code">
                            <div class="stat-icon"><span class="material-symbols-rounded">{{ type.icon }}</span></div>
                            <div><strong>{{ type.name }}</strong><span>{{ type.note }}</span></div>
                        </button>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head"><div><strong>2 · Leave period</strong><p>Pick a start and end date, then set sessions</p></div></div>
                    <div class="card-body grid grid-2">
                        <div class="field"><label>Start date</label><DatePicker v-model="form.start" :holidays="holidays" :min="todayISO()" /></div>
                        <div class="field"><label>End date</label><DatePicker v-model="form.end" :holidays="holidays" :min="form.start || todayISO()" /></div>
                        <div class="field"><label>Start session</label><select v-model="form.ss" class="select"><option v-for="option in sessionOptions()" :key="option.code" :value="option.code">{{ option.label }}</option></select></div>
                        <div class="field"><label>End session</label><select v-model="form.es" class="select"><option v-for="option in sessionOptions()" :key="option.code" :value="option.code">{{ option.label }}</option></select></div>
                        <div v-if="validRange" class="attention" style="grid-column: 1 / -1"><span class="material-symbols-rounded">info</span><span>{{ workingDayCount }} working day(s) selected · calculated leave: <strong>{{ days }} day(s)</strong>.</span></div>
                        <div v-if="overBalance" class="attention" style="grid-column: 1 / -1; border-color: var(--danger); background: color-mix(in srgb, var(--danger) 9%, var(--surface))"><span class="material-symbols-rounded">error_outline</span><span>This exceeds your {{ selectedType.name }} balance of {{ balance }} day(s).</span></div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head"><div><strong>3 · Details</strong><p>Reason, handover, and supporting document</p></div></div>
                    <div class="card-body grid" style="gap: 14px">
                        <div class="field"><label>Reason</label><textarea v-model="form.reason" class="textarea" placeholder="Explain the reason for this leave request"></textarea></div>
                        <div class="grid grid-2">
                            <div class="field"><label>Substitute / Handover person</label><select v-model="form.handover" class="select" :disabled="!requiresSubstitute && form.waived"><option value="">No substitute</option><option v-for="person in people" :key="person.staff_id" :value="person.staff_id">{{ person.full_name }} · {{ person.department_code }}</option></select></div>
                            <div class="field"><label>Supporting document</label><input ref="fileInput" class="input" type="file" accept=".pdf,.jpg,.jpeg,.png" @change="file = $event.target.files?.[0] || null" /><span style="font-size: 10px; color: var(--muted)">PDF, JPG, or PNG · max 5 MB</span></div>
                        </div>
                        <label class="checkbox"><input v-model="form.waived" type="checkbox" /> Waive substitute requirement (HR approval required)</label>
                        <div v-if="requiresSubstitute && !form.handover" class="attention"><span class="material-symbols-rounded">warning</span><span>{{ selectedType.name }} requires a substitute or a waiver.</span></div>
                    </div>
                </section>
            </div>

            <div class="grid" style="gap: 16px; align-content: start">
                <section class="card">
                    <div class="card-head"><strong>Request summary</strong></div>
                    <div class="card-body grid" style="gap: 12px">
                        <div class="detail-row"><span>Leave type</span><strong>{{ selectedType.name }}</strong></div>
                        <div class="detail-row"><span>Period</span><strong>{{ validRange ? `${formatDate(form.start)} – ${formatDate(form.end)}` : 'Not selected' }}</strong></div>
                        <div class="detail-row"><span>Duration</span><strong>{{ days }} day(s)</strong></div>
                        <div class="detail-row"><span>Balance before</span><strong>{{ balance }} day(s)</strong></div>
                        <div class="detail-row"><span>Balance after</span><strong :style="{ color: overBalance ? 'var(--danger)' : 'inherit' }">{{ balance - days }} day(s)</strong></div>
                        <div class="detail-row"><span>Substitute</span><strong>{{ handoverName || (form.waived ? 'Waived' : 'Not set') }}</strong></div>
                        <div class="divider" style="margin: 4px 0"></div>
                        <button class="btn btn-primary" type="button" :disabled="saving" @click="save(false)">{{ saving ? 'Saving…' : (editingId ? 'Resubmit request' : 'Submit request') }}</button>
                        <button class="btn" type="button" :disabled="saving" @click="save(true)">Save as draft</button>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head"><strong>Policy reminder</strong></div>
                    <div class="card-body grid" style="gap: 10px; font-size: 11px; color: var(--muted)">
                        <div class="inline-meta"><span class="material-symbols-rounded">check_circle</span>{{ selectedType.desc }}</div>
                        <div class="inline-meta"><span class="material-symbols-rounded">calendar_month</span>{{ selectedType.note }}</div>
                        <div class="inline-meta"><span class="material-symbols-rounded">account_tree</span>Substitute → Manager → HR Admin</div>
                        <div class="inline-meta"><span class="material-symbols-rounded">history</span>All actions are recorded in the audit trail.</div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>
