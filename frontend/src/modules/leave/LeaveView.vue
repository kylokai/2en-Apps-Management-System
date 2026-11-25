<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import '../../leave/styles/integration.css';
import { screensHtml } from '../../leave/screens.js';
import { state, hydrate } from '../../leave/core.js';
import { apiRequest } from '../../leave/api.js';
import { setLeaveSession } from '../../leave/session.js';
import { bindEvents } from '../../leave/events.js';
import { initDatePicker } from '../../leave/datepicker.js';
import { ALLOWED, TITLES, applyRole, navigate, renderAll } from '../../leave/router.js';
import { renderDepartmentFilters } from '../../leave/calendar.js';

const props = defineProps({
  currentUser: { type: Object, default: null },
});

const ready = ref(false);
const error = ref('');
const role = ref('staff');
const activeScreen = ref('dashboard');

const allowedScreens = computed(() => ALLOWED[role.value] || ALLOWED.staff);

watch(() => props.currentUser, (user) => setLeaveSession(user), { immediate: true });

function go(screen) {
  navigate(screen);
  activeScreen.value = state.screen;
}

onMounted(async () => {
  setLeaveSession(props.currentUser);
  state.screen = 'dashboard';
  activeScreen.value = 'dashboard';
  bindEvents();
  initDatePicker();

  try {
    const data = await apiRequest('bootstrap');
    hydrate(data);
    role.value = state.role;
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
  <div class="leave-module">
    <div v-if="error" class="leave-error">{{ error }}</div>
    <template v-else>
      <div class="leave-subnav">
        <button
          v-for="screen in allowedScreens"
          :key="screen"
          type="button"
          :class="{ active: activeScreen === screen }"
          @click="go(screen)"
        >
          {{ TITLES[screen] }}
        </button>
      </div>
      <div v-show="ready" v-html="screensHtml"></div>
    </template>
  </div>
</template>

<style scoped>
.leave-subnav {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  margin-bottom: 16px;
  padding: 6px;
  background: var(--silver-50);
  border: 1px solid var(--silver-200);
  border-radius: 12px;
}
.leave-subnav button {
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: var(--silver-500);
  padding: 7px 12px;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}
.leave-subnav button:hover {
  background: var(--royal-100);
  color: var(--royal-700);
}
.leave-subnav button.active {
  background: var(--royal-600);
  color: #fff;
}
body.dark .leave-subnav {
  background: var(--silver-100);
}
.leave-error {
  padding: 16px;
  border: 1px solid var(--danger);
  border-radius: 12px;
  color: var(--danger);
  background: var(--danger-bg);
}
</style>
