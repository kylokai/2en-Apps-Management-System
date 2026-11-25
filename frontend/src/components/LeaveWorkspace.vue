<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { screensHtml } from '../leave/screens.js';
import { state, hydrate } from '../leave/core.js';
import { apiRequest } from '../leave/api.js';
import { bindEvents } from '../leave/events.js';
import { initDatePicker } from '../leave/datepicker.js';
import { applyRole } from '../leave/router.js';
import { clearToken } from '../api.js';

const emit = defineEmits(['logout', 'unauthorized']);
const ready = ref(false);
const failed = ref('');

const onLogout = () => emit('logout');
const onUnauthorized = () => {
    clearToken();
    emit('unauthorized');
};

onMounted(async () => {
    if (localStorage.getItem('leave_dark') === '1') {
        document.documentElement.classList.add('dark');
    }
    window.addEventListener('leave:logout', onLogout);
    window.addEventListener('leave:unauthorized', onUnauthorized);
    try {
        const data = await apiRequest('bootstrap');
        hydrate(data);
        state.screen = 'dashboard';
        bindEvents();
        initDatePicker();
        applyRole();
        ready.value = true;
    } catch (error) {
        failed.value = error.message || 'Could not load the leave module.';
        emit('unauthorized');
    }
});

onUnmounted(() => {
    window.removeEventListener('leave:logout', onLogout);
    window.removeEventListener('leave:unauthorized', onUnauthorized);
});
</script>

<template>
    <div v-if="!failed" v-show="ready" v-html="screensHtml"></div>
    <div v-else class="workspace-error">{{ failed }}</div>
</template>
