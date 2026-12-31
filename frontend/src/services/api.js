import axios from 'axios';

// Token keys diasingkan mengikut modul supaya tidak bertindih
const LEAVE_TOKEN_KEY = 'hr_token';
const PROFILE_TOKEN_KEY = 'hrApiToken';

// API base URL strategy:
// - Dev: default '/api' + Vite proxy (frontend/vite.config.js) forwards to backend.
// - Prod: set VITE_API_BASE_URL in frontend/.env (or build env) to the deployed API origin/path,
//   e.g. https://api.example.com/api
const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  headers: {
    'Accept': 'application/json',
  },
});

// Header dari modul Attendance
api.interceptors.request.use((config) => {
  const email = localStorage.getItem('auth_email');
  if (email) {
    config.headers['X-User-Email'] = email;
  }
  return config;
});

// Fungsi & header dari modul Leave
export function getAuthToken() {
  return localStorage.getItem(LEAVE_TOKEN_KEY);
}

export function setAuthToken(token) {
  if (token) localStorage.setItem(LEAVE_TOKEN_KEY, token);
  else clearAuthToken();
}

export function clearAuthToken() {
  localStorage.removeItem(LEAVE_TOKEN_KEY);
}

api.interceptors.request.use((config) => {
  const token = getAuthToken();
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      clearAuthToken();
      localStorage.removeItem('hr_user');
      window.dispatchEvent(new CustomEvent('leave:unauthorized'));
    }
    return Promise.reject(error);
  },
);

// Fungsi & header dari modul Profile
/** Store the bearer token issued at login and send it on every request. */
export function setApiToken(token) {
  try {
    if (token) localStorage.setItem(PROFILE_TOKEN_KEY, token);
    else localStorage.removeItem(PROFILE_TOKEN_KEY);
  } catch (e) {
    // Storage may be unavailable in private browsing; in-memory header still works.
  }
  if (token) api.defaults.headers.common.Authorization = `Bearer ${token}`;
  else delete api.defaults.headers.common.Authorization;
}

export function clearApiToken() {
  setApiToken(null);
}

try {
  const saved = localStorage.getItem(PROFILE_TOKEN_KEY);
  if (saved) api.defaults.headers.common.Authorization = `Bearer ${saved}`;
} catch (e) {
  // Ignore storage failures.
}

export default api;