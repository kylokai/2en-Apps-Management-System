<script setup>
import AppIcon from '../../components/AppIcon.vue';
import PayslipPanel from './PayslipPanel.vue';

defineProps({
  currentUser: { type: Object, required: true },
  staffList: { type: Array, default: () => [] },
});

const emit = defineEmits(['notify']);
</script>

<template>
  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title">Payslip records</div>
        <div class="card-sub">Monthly payroll documents · HR upload and review</div>
      </div>
      <span class="pill green"><i class="dot"></i>HR authority</span>
    </div>

    <div class="notice">
      <AppIcon name="lock" :size="16" />
      <div>
        <b>Restricted payroll area.</b>
        HR uploads one payslip per employee per month and can review every record. Re-uploading the same month
        keeps a version history. Employees only ever receive their own payslips in their Staff Profile →
        Statutory &amp; Payroll section.
      </div>
    </div>

    <PayslipPanel
      :current-user="currentUser"
      :staff-list="staffList"
      @notify="emit('notify', $event)"
    />
  </div>
</template>
