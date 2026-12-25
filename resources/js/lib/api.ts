import axios from 'axios';
export const api = axios.create({ baseURL: '/api', headers: { Accept: 'application/json' } });
api.interceptors.request.use((config) => {
  const token = localStorage.getItem('supportdesk_token');
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});
api.interceptors.response.use((r) => r, (error) => {
  if (error.response?.status === 401 && !String(error.config?.url ?? '').includes('/login')) {
    localStorage.removeItem('supportdesk_token'); localStorage.removeItem('supportdesk_user');
    if (window.location.pathname !== '/login') window.location.assign('/login');
  }
  return Promise.reject(error);
});
export function apiError(error: unknown): string {
  const e = error as { response?: { data?: { message?: string; errors?: Record<string,string[]> } } };
  const errors = e.response?.data?.errors;
  if (errors) return Object.values(errors).flat()[0] ?? 'Something went wrong.';
  return e.response?.data?.message ?? 'Something went wrong. Please try again.';
}

export async function downloadFile(path: string, filename: string): Promise<void> {
  const response = await api.get(path, { responseType: 'blob' });
  const url = URL.createObjectURL(response.data as Blob);
  const link = document.createElement('a');
  link.href = url; link.download = filename; link.click();
  URL.revokeObjectURL(url);
}
