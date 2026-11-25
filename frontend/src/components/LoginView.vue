<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { api, setToken, errorMessage } from '../api.js';

const emit = defineEmits(['logged-in']);

const demo = [
    ['Boss', 'ahmad.fauzi@2enapps.com'],
    ['HR Admin', 'siti.aminah@2enapps.com'],
    ['HR Manager', 'nurul.aini@2enapps.com'],
    ['DEV Manager', 'li.wei.ming@2enapps.com'],
    ['DEV Staff', 'aina.najwa@2enapps.com'],
    ['DEV Intern', 'arun.kumar@2enapps.com'],
    ['QA Manager', 'hafiz.rahman@2enapps.com'],
    ['QA Staff', 'priya.raman@2enapps.com'],
    ['BA Manager', 'daniel.lim@2enapps.com'],
    ['PROJECT Manager', 'ravi.menon@2enapps.com'],
];

const email = ref('');
const password = ref('');
const error = ref('');
const signingIn = ref(false);
const demoVisible = ref(false);

const showEmail = value => String(value).replace('@', ' [at] ');

function useDemo(value) {
    email.value = value;
    password.value = '2enapps123';
    error.value = '';
}

async function submit() {
    error.value = '';
    if (!email.value.trim() || !password.value) {
        error.value = 'Company email and password are required.';
        return;
    }
    signingIn.value = true;
    try {
        const response = await api.post('/login', {
            email: email.value.trim(),
            password: password.value,
        });
        if (!response.data?.token) {
            error.value = 'Sign in failed. Please try again.';
            return;
        }
        setToken(response.data.token);
        emit('logged-in');
    } catch (err) {
        error.value = errorMessage(err, 'Sign in failed. Please try again.');
    } finally {
        signingIn.value = false;
    }
}

onMounted(() => document.body.classList.add('login-body'));
onUnmounted(() => document.body.classList.remove('login-body'));
</script>

<template>
    <div class="login-body login-shell">
        <svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
            <symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></symbol>
            <symbol id="i-lock" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></symbol>
        </defs></svg>
        <div class="login-wrap">
            <div class="login-card">
                <div class="login-brand">
                    <div class="login-logo">2E</div>
                    <div><strong>2EN APPS MANAGEMENT</strong><span>HR System · Malaysia</span></div>
                </div>
                <h1>Sign in to Leave Application</h1>
                <p class="login-sub">Use your company email and password to continue.</p>
                <div v-if="error" id="loginError" class="login-error">{{ error }}</div>
                <div v-else id="loginError" class="login-error" hidden></div>
                <form id="loginForm" @submit.prevent="submit">
                    <label for="loginEmail">Company email</label>
                    <div class="login-input">
                        <svg class="ic"><use href="#i-user"/></svg>
                        <input id="loginEmail" v-model="email" type="email" autocomplete="username" required>
                    </div>
                    <label for="loginPassword">Password</label>
                    <div class="login-input">
                        <svg class="ic"><use href="#i-lock"/></svg>
                        <input id="loginPassword" v-model="password" type="password" autocomplete="current-password" required>
                    </div>
                    <button id="loginSubmit" class="btn primary login-submit" type="submit" :disabled="signingIn">
                        {{ signingIn ? 'Signing in…' : 'Sign in' }}
                    </button>
                </form>
                <div class="login-hint">
                    <button id="demoToggle" class="link" type="button" @click="demoVisible = !demoVisible">
                        {{ demoVisible ? 'Hide demo accounts' : 'View demo accounts' }}
                    </button>
                </div>
                <div id="demoBox" :hidden="!demoVisible">
                    <p>Demo accounts · password <b>2enapps123</b></p>
                    <div id="demoList" class="demo-list">
                        <div v-for="[label, address] in demo" :key="address" class="demo-row">
                            <b>{{ label }}</b>
                            <span>{{ showEmail(address) }}</span>
                            <button type="button" @click="useDemo(address)">Use</button>
                        </div>
                        <div class="demo-row">
                            <b>Other 7</b>
                            <span>One manager, staff and intern in each remaining department</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="login-foot">© 2026 2EN Apps Management · Malaysia</div>
        </div>
    </div>
</template>
