<script setup>
import { computed, ref } from 'vue';
import { canAccess, markRead, notifications, notify, setScreen, state } from '../store';
import { errorMessage } from '../api';

const emit = defineEmits(['close']);
const tab = ref('all');
const busy = ref(false);

const unread = computed(() => notifications.value.filter((item) => !Number(item.is_read)));
const shown = computed(() => tab.value === 'unread' ? unread.value : notifications.value);

async function read(item) {
    try {
        await markRead([Number(item.id)]);
        const target = canAccess(item.target_screen) ? item.target_screen : 'requests';
        setScreen(target);
        emit('close');
    } catch (error) {
        notify(errorMessage(error, 'Unable to update notification.'), 'danger');
    }
}

async function readAll() {
    if (!unread.value.length) return;
    busy.value = true;
    try {
        await markRead(unread.value.map((item) => Number(item.id)));
        notify('All notifications marked as read.');
    } catch (error) {
        notify(errorMessage(error, 'Unable to update notifications.'), 'danger');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="notification-panel">
        <div class="card-head">
            <div><strong>Notifications</strong><p>{{ state.bundle.unread }} unread</p></div>
            <div style="display: flex; gap: 6px">
                <button class="btn btn-sm btn-ghost" type="button" :disabled="busy || !unread.length" @click="readAll">Mark all read</button>
                <button class="icon-button" type="button" @click="emit('close')"><span class="material-symbols-rounded">close</span></button>
            </div>
        </div>
        <div style="padding: 10px 12px 0">
            <div class="tabs"><button class="tab" :class="{ active: tab === 'all' }" type="button" @click="tab = 'all'">All</button><button class="tab" :class="{ active: tab === 'unread' }" type="button" @click="tab = 'unread'">Unread · {{ unread.length }}</button></div>
        </div>
        <div style="max-height: 380px; overflow-y: auto; margin-top: 10px">
            <div v-for="item in shown" :key="item.id" class="notification-item" :class="{ unread: !Number(item.is_read) }" @click="read(item)">
                <strong>{{ item.title }}</strong>
                <p>{{ item.body || item.category }}</p>
                <span>{{ item.time }} · {{ item.reference || 'Leave module' }}</span>
            </div>
            <div v-if="!shown.length" class="empty"><span class="material-symbols-rounded">notifications_off</span><strong>No notifications</strong>You are all caught up.</div>
        </div>
    </div>
</template>
