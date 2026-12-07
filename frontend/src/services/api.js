import axios from 'axios';

const api = axios.create({
  baseURL: 'http://127.0.0.1:8000/api',
  headers: {
    'Accept': 'application/json',
  },
});

api.interceptors.request.use((config) => {
  const email = localStorage.getItem('auth_email');
  if (email) {
    config.headers['X-User-Email'] = email;
  }
  return config;
});

export default api;