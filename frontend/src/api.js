import axios from 'axios';

const TOKEN_KEY = 'leave_module_token';

export const api = axios.create({
    baseURL: import.meta.env.VITE_API_URL || '/api',
    headers: { Accept: 'application/json' },
});

export function getSavedToken() {
    return localStorage.getItem(TOKEN_KEY) || '';
}

export function setToken(token) {
    localStorage.setItem(TOKEN_KEY, token);
}

export function clearToken() {
    localStorage.removeItem(TOKEN_KEY);
}

api.interceptors.request.use((config) => {
    const token = getSavedToken();
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});

api.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error.response?.status === 401) {
            clearToken();
            window.dispatchEvent(new CustomEvent('leave:unauthorized'));
        }
        return Promise.reject(error);
    }
);

export function errorMessage(error, fallback = 'Something went wrong.') {
    const data = error.response?.data;
    if (data?.errors) {
        const values = Object.values(data.errors).flat();
        if (values.length) return values[0];
    }
    return data?.message || fallback;
}
