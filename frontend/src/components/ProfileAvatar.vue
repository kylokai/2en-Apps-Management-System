<script setup>
import { computed } from 'vue';
import AppIcon from './AppIcon.vue';
import { photoFor, choosePhoto } from '../composables/profilePhoto';

const props = defineProps({
  employeeKey: { type: [String, Number], default: '' },
  name: { type: String, default: 'Profile' },
  size: { type: String, default: 'md' },
  tone: { type: String, default: '' },
  editable: { type: Boolean, default: false },
});

const emit = defineEmits(['photo-changed']);
const src = computed(() => photoFor(props.employeeKey));

function changePhoto() {
  choosePhoto(props.employeeKey, (fileName) => emit('photo-changed', fileName));
}
</script>

<template>
  <span v-if="!editable" :class="['avatar', size, tone]">
    <img :src="src" :alt="`${name} profile picture`" />
  </span>
  <span v-else class="avatar-wrap">
    <span :class="['avatar', size, tone]">
      <img :src="src" :alt="`${name} profile picture`" />
    </span>
    <button
      type="button"
      class="photo-edit"
      title="Change profile picture"
      aria-label="Change profile picture"
      @click.stop="changePhoto"
    >
      <AppIcon name="camera" :size="12" />
    </button>
  </span>
</template>
