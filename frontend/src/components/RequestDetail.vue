<script setup>
import { ref, watch } from 'vue';
import { formatDate, initials, statusMeta, typeMeta } from '../utils';

const props = defineProps({
    request: { type: Object, required: true },
    mode: { type: String, default: 'view' },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'edit', 'cancel', 'decide']);
const remark = ref('');

watch(() => props.request?.id, () => {
    remark.value = '';
});

function stepIcon(status) {
    if (status === 'approved') return 'check_circle';
    if (status === 'rejected') return 'cancel';
    if (status === 'clarify') return 'help_center';
    return 'schedule';
}

function stepTone(status) {
    if (status === 'approved') return 'ok';
    if (status === 'rejected') return 'bad';
    if (status === 'clarify') return 'warn';
    return '';
}

function timelineTone(status) {
    return String(status || '').toLowerCase() === 'ok' ? 'ok' : String(status || '').toLowerCase() === 'bad' ? 'bad' : String(status || '').toLowerCase() === 'warn' ? 'warn' : '';
}
</script>

<template>
    <div class="modal-backdrop" @click.self="emit('close')">
        <div class="modal">
            <div class="modal-head">
                <div>
                    <strong>Leave request {{ request.id }}</strong>
                    <div style="font-size: 11px; color: var(--muted)">Submitted {{ request.submitted || '—' }}</div>
                </div>
                <div style="display: flex; gap: 8px; align-items: center">
                    <span class="badge" :class="`badge-${statusMeta(request.status).tone}`">{{ statusMeta(request.status).label }}</span>
                    <button class="icon-button" type="button" @click="emit('close')"><span class="material-symbols-rounded">close</span></button>
                </div>
            </div>

            <div class="modal-body">
                <div style="display: flex; gap: 14px; align-items: center; margin-bottom: 18px">
                    <div class="stat-icon"><span class="material-symbols-rounded">{{ typeMeta(request.type).icon }}</span></div>
                    <div>
                        <strong style="font-size: 15px">{{ typeMeta(request.type).name }}</strong>
                        <div style="color: var(--muted); font-size: 11px">{{ request.days }} day{{ request.days === 1 ? '' : 's' }} · {{ request.ss }} → {{ request.es }}</div>
                    </div>
                </div>

                <div class="detail-grid">
                    <div class="detail-row"><span>Applicant</span><strong>{{ request.owner }}</strong></div>
                    <div class="detail-row"><span>Staff ID / Department</span><strong>{{ request.owner_staff_id }} · {{ request.dept || '—' }}</strong></div>
                    <div class="detail-row"><span>Start date</span><strong>{{ formatDate(request.start) }}</strong></div>
                    <div class="detail-row"><span>End date</span><strong>{{ formatDate(request.end) }}</strong></div>
                    <div class="detail-row"><span>Substitute</span><strong>{{ request.waived ? 'Waived' : (request.handover || '—') }}</strong></div>
                    <div class="detail-row"><span>Attachment</span><strong>{{ request.file || 'No file' }}</strong></div>
                    <div class="detail-row" v-if="request.carry_days"><span>Carry forward</span><strong>{{ request.carry_days }} day(s) from {{ request.carry_year }}</strong></div>
                </div>

                <div class="divider"></div>
                <p class="section-title">Reason</p>
                <div style="background: var(--surface-alt); border-radius: 12px; padding: 12px; font-size: 12px">{{ request.reason || 'No reason provided.' }}</div>

                <div class="divider"></div>
                <p class="section-title">Approval chain</p>
                <div class="grid" style="gap: 10px">
                    <div v-for="(step, index) in request.steps || []" :key="index" style="display: flex; justify-content: space-between; gap: 12px; align-items: center; border: 1px solid var(--border); border-radius: 11px; padding: 10px 12px">
                        <div style="display: flex; gap: 10px; align-items: center">
                            <span class="material-symbols-rounded" :style="{ color: step.status === 'approved' ? 'var(--success)' : step.status === 'rejected' ? 'var(--danger)' : 'var(--muted)' }">{{ stepIcon(step.status) }}</span>
                            <div><strong style="font-size: 12px">{{ step.name }}</strong><div style="font-size: 10px; color: var(--muted)">Step {{ index + 1 }} · {{ step.role }}</div></div>
                        </div>
                        <span class="badge" :class="step.status === 'approved' ? 'badge-success' : step.status === 'rejected' ? 'badge-danger' : 'badge-muted'">{{ step.status || 'pending' }}</span>
                    </div>
                </div>

                <div class="divider"></div>
                <p class="section-title">Timeline</p>
                <div class="timeline">
                    <div v-for="(item, index) in request.timeline || []" :key="index" class="timeline-item">
                        <div class="timeline-dot" :class="timelineTone(item.status)"><span class="material-symbols-rounded">{{ timelineTone(item.status) === 'ok' ? 'check' : timelineTone(item.status) === 'bad' ? 'close' : 'schedule' }}</span></div>
                        <div><strong>{{ item.label }}</strong><p>{{ item.note || item.by || '' }} · {{ item.time || '' }}</p></div>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <template v-if="mode === 'inbox'">
                    <div class="field" style="flex: 1; min-width: 220px"><label for="review-remark">Remark (optional)</label><input id="review-remark" v-model="remark" class="input" placeholder="Add a note for the applicant" /></div>
                    <button class="btn" type="button" :disabled="busy" @click="emit('decide', { decision: 'clarify', remark })">Clarify</button>
                    <button class="btn btn-danger" type="button" :disabled="busy" @click="emit('decide', { decision: 'reject', remark })">Reject</button>
                    <button class="btn btn-primary" type="button" :disabled="busy" @click="emit('decide', { decision: 'approve', remark })">Approve</button>
                </template>
                <template v-else>
                    <button class="btn btn-ghost" type="button" @click="emit('close')">Close</button>
                    <button v-if="mode === 'owner'" class="btn" type="button" @click="emit('cancel')">Cancel request</button>
                    <button v-if="mode === 'owner'" class="btn btn-primary" type="button" @click="emit('edit')">Edit / resubmit</button>
                </template>
            </div>
        </div>
    </div>
</template>
