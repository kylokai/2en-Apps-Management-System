<script setup>
import { nextTick, onMounted, ref } from 'vue';
import '../../leave/styles/integration.css';
import { screensHtml } from '../../leave/screens.js';
import { state, hydrate } from '../../leave/core.js';
import { apiRequest } from '../../leave/api.js';
import { bindEvents } from '../../leave/events.js';
import { initDatePicker } from '../../leave/datepicker.js';
import { applyRole, renderAll } from '../../leave/router.js';
import { renderDepartmentFilters } from '../../leave/calendar.js';

const ready = ref(false);
const error = ref('');

onMounted(async () => {
  bindEvents();
  initDatePicker();

  try {
    const data = await apiRequest('bootstrap');
    hydrate(data);
    window.dispatchEvent(new CustomEvent('leave:ready', { detail: { role: state.role, screen: state.screen } }));
    ready.value = true;
    await nextTick();
    applyRole();
    renderAll();
    renderDepartmentFilters();
  } catch (err) {
    error.value = err.message || 'Unable to load the Leave module.';
  }
});
</script>

<template>
  <div class="leave-module leave-enterprise">
    <div v-if="error" class="leave-error">{{ error }}</div>
    <div v-else v-show="ready" v-html="screensHtml"></div>
  </div>
</template>

<style scoped>
.leave-error {
  padding: 16px;
  border: 1px solid var(--danger);
  border-radius: 12px;
  color: var(--danger);
  background: var(--danger-bg);
}
</style>
