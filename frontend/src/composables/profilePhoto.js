import { reactive } from 'vue';

const STORAGE_KEY = 'hrProfilePhotos';

function loadPhotos() {
  try {
    return JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
  } catch (e) {
    return {};
  }
}

const photos = reactive(loadPhotos());

export const DEFAULT_AVATAR = '/avatar-placeholder.svg';

export function photoFor(employeeKey) {
  return employeeKey ? photos[employeeKey] || DEFAULT_AVATAR : DEFAULT_AVATAR;
}

export function setPhotoFor(employeeKey, dataUrl) {
  if (!employeeKey) return;
  photos[employeeKey] = dataUrl;
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(photos));
  } catch (e) {
    // Storage may be full or disabled; the photo still shows for this session.
  }
}

export function clearPhotoFor(employeeKey) {
  if (!employeeKey) return;
  delete photos[employeeKey];
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(photos));
  } catch (e) {
    // Ignore storage failures.
  }
}

export function choosePhoto(employeeKey, onDone) {
  if (!employeeKey) return;
  const input = document.createElement('input');
  input.type = 'file';
  input.accept = 'image/*';
  input.onchange = () => {
    const file = input.files && input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
      setPhotoFor(employeeKey, String(reader.result));
      if (onDone) onDone(file.name);
    };
    reader.readAsDataURL(file);
  };
  input.click();
}
