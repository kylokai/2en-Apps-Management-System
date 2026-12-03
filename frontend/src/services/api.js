import axios from 'axios';

const TOKEN_KEY = 'hrApiToken';

const api = axios.create({
  baseURL: 'http://127.0.0.1:8000/api',
  headers: {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
  },
});

/** Store the bearer token issued at login and send it on every request. */
export function setApiToken(token) {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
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
  const saved = localStorage.getItem(TOKEN_KEY);
  if (saved) api.defaults.headers.common.Authorization = `Bearer ${saved}`;
} catch (e) {
  // Ignore storage failures.
}

export default api;
