export type ApiError = { error: string; code?: string; details?: any };
const BASE = import.meta.env.VITE_API_BASE || '/pos/api';
async function req<T>(path: string, opts: RequestInit = {}): Promise<T> {
  const method = (opts.method || 'GET').toUpperCase();
  const headers: any = { ...(opts.headers || {}) };
  if (method !== 'GET') { headers['Content-Type'] = 'application/json'; headers['X-VANTEX-REQUESTED'] = '1'; }
  const res = await fetch(BASE + path, {
    credentials: 'include',
    headers,
    ...opts
  });
  const text = await res.text();
  let data: any = null;
  try { data = text ? JSON.parse(text) : null; } catch { data = { error: text || 'Invalid server response' }; }
  if (!res.ok) {
    const msg = (data && (data.error || data.message)) || `Request failed (${res.status})`;
    const err: any = new Error(msg); err.status = res.status; err.data = data; throw err;
  }
  return data as T;
}
export const api = {
  get: <T>(p: string) => req<T>(p),
  post: <T>(p: string, body?: any) => req<T>(p, { method: 'POST', body: JSON.stringify(body ?? {}) }),
  put: <T>(p: string, body?: any) => req<T>(p, { method: 'PUT', body: JSON.stringify(body ?? {}) }),
  del: <T>(p: string) => req<T>(p, { method: 'DELETE' }),
};
export function fmtMoney(amount: number | string, currency = 'KES') {
  const n = Number(amount || 0);
  return currency + ' ' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
export function fmtDate(s?: string) {
  if (!s) return '—';
  const d = new Date(s.replace(' ', 'T'));
  if (isNaN(d.getTime())) return s;
  return d.toLocaleString(undefined, { year:'numeric', month:'short', day:'2-digit', hour:'2-digit', minute:'2-digit' });
}
