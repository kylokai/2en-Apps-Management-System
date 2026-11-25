<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import LoginView from './components/LoginView.vue';
import LeaveWorkspace from './components/LeaveWorkspace.vue';
import { clearToken, getSavedToken } from './api.js';

const authenticated = ref(Boolean(getSavedToken()));

function onUnauthorized() {
    clearToken();
    authenticated.value = false;
}

function onLogout() {
    clearToken();
    authenticated.value = false;
}

onMounted(() => {
    window.addEventListener('leave:unauthorized', onUnauthorized);
});

onUnmounted(() => {
    window.removeEventListener('leave:unauthorized', onUnauthorized);
});
</script>

<template>
    <LoginView v-if="!authenticated" @logged-in="authenticated = true" />
    <LeaveWorkspace v-else @logout="onLogout" @unauthorized="onUnauthorized" />
</template>
