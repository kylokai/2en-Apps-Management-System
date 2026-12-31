import axios from 'axios';

const TOKEN_KEY = 'hr_token';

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
  return localStorage.getItem(TOKEN_KEY);
}

export function setAuthToken(token) {
  if (token) localStorage.setItem(TOKEN_KEY, token);
  else clearAuthToken();
}

export function clearAuthToken() {
  localStorage.removeItem(TOKEN_KEY);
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

export default api;