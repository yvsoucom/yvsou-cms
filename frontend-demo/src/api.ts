// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: MIT

export type ApiEnvelope<T> = {
  success: boolean;
  message: string;
  data: T;
  error: unknown;
  meta: unknown;
};

export type ApiUser = {
  id: number;
  name: string;
  alias_name?: string | null;
  email: string;
  role?: string;
};

export type ApiPost = {
  id: number;
  post_title: string;
  post_content?: string;
  post_date?: string;
  updated_at?: string;
  post_status?: number;
  domain_id?: string;
};

export type ApiDomain = {
  domainid: string;
  userid?: number;
  m_type?: string;
  cDate?: string;
  sem?: string;
};

export type ApiDomainCreate = { parent_domainid: string; title: string; lang: number; description?: string };

export type ApiToken = { id: number; name: string; is_revoked: boolean; scopes: string[] };

export type ApiLogin = {
  token_type: 'Bearer';
  access_token: string;
  user: ApiUser;
};

const configuredBase = (import.meta.env.VITE_API_BASE_URL ?? '').trim().replace(/\/$/, '');
const TOKEN_KEY = 'yvsou-cms-api-token';
const WRITE_TOKEN_KEY = 'yvsou-cms-write-token-v2';
const WRITE_TOKEN_ID_KEY = 'yvsou-cms-write-token-id-v2';

export function isApiConfigured(): boolean {
  return configuredBase.length > 0;
}

export function getApiToken(): string | null {
  return localStorage.getItem(TOKEN_KEY);
}

export function saveApiToken(token: string): void {
  localStorage.setItem(TOKEN_KEY, token);
}

export function clearApiToken(): void {
  localStorage.removeItem(TOKEN_KEY);
  localStorage.removeItem(WRITE_TOKEN_KEY);
  localStorage.removeItem(WRITE_TOKEN_ID_KEY);
  localStorage.removeItem('yvsou-cms-write-token');
  localStorage.removeItem('yvsou-cms-write-token-id');
}

export function getWriteToken(): string | null { return localStorage.getItem(WRITE_TOKEN_KEY); }
export function getWriteTokenId(): number | null { const value = localStorage.getItem(WRITE_TOKEN_ID_KEY); return value ? Number(value) : null; }
export function saveWriteToken(token: string, id: number): void { localStorage.setItem(WRITE_TOKEN_KEY, token); localStorage.setItem(WRITE_TOKEN_ID_KEY, String(id)); }
export function clearWriteToken(): void { localStorage.removeItem(WRITE_TOKEN_KEY); localStorage.removeItem(WRITE_TOKEN_ID_KEY); }

export class ApiError extends Error {
  constructor(message: string, public readonly status: number, public readonly details?: unknown) {
    super(message);
    this.name = 'ApiError';
  }
}

async function request<T>(path: string, init: RequestInit = {}, authToken: string | null | undefined = undefined): Promise<T> {
  if (!isApiConfigured()) {
    throw new ApiError('Set VITE_API_BASE_URL to connect this demo to a YVSOU-CMS server.', 0);
  }

  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  if (init.body && !(init.body instanceof FormData) && !headers.has('Content-Type')) headers.set('Content-Type', 'application/json');
  const token = authToken === undefined ? getApiToken() : authToken;
  if (token) headers.set('Authorization', `Bearer ${token}`);

  let response: Response;
  try {
    response = await fetch(`${configuredBase}${path}`, { ...init, headers });
  } catch {
    throw new ApiError('Cannot reach the API server. Check its URL and CORS configuration.', 0);
  }

  const payload = await response.json().catch(() => null) as ApiEnvelope<T> | null;
  if (!response.ok || !payload?.success) {
    const message = payload?.message || `API request failed (HTTP ${response.status}).`;
    throw new ApiError(message, response.status, payload?.error);
  }
  return payload.data;
}

export function login(email: string, password: string): Promise<ApiLogin> {
  return request<ApiLogin>('/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email, password }),
  });
}

export function currentUser(): Promise<ApiUser> {
  return request<ApiUser>('/auth/me');
}

export function logout(): Promise<null> {
  return request<null>('/auth/logout', { method: 'POST' });
}

export async function listPosts(): Promise<ApiPost[]> {
  const result = await request<{ data?: ApiPost[] } | ApiPost[]>('/posts', {}, null);
  return Array.isArray(result) ? result : (result.data ?? []);
}

export async function listDomains(): Promise<ApiDomain[]> {
  const result = await request<{ data?: ApiDomain[] } | ApiDomain[]>('/domains', {}, null);
  return Array.isArray(result) ? result : (result.data ?? []);
}

export async function listUsers(): Promise<ApiUser[]> {
  const result = await request<{ data?: ApiUser[] } | ApiUser[]>('/users');
  return Array.isArray(result) ? result : (result.data ?? []);
}

export async function listTokens(): Promise<ApiToken[]> {
  const result = await request<{ data?: ApiToken[] } | ApiToken[]>('/tokens');
  return Array.isArray(result) ? result : (result.data ?? []);
}

export function revokeToken(id: number): Promise<null> {
  return request<null>(`/tokens/${id}`, { method: 'DELETE' });
}

export async function createWriteToken(): Promise<string> {
  const result = await request<{ id: number; access_token: string }>('/tokens', {
    method: 'POST',
    body: JSON.stringify({ name: 'Vue frontend demo', scopes: ['posts.write', 'domains.write', 'bookings.read', 'bookings.write'], expires_in_days: 30 }),
  });
  saveWriteToken(result.access_token, result.id);
  return result.access_token;
}

export function createPost(payload: { groupid: string; post_title: string; post_content: string }): Promise<ApiPost> {
  return request<ApiPost>('/posts', { method: 'POST', body: JSON.stringify(payload) }, getWriteToken());
}

export function updatePost(id: number, payload: { post_title: string; post_content: string }): Promise<ApiPost> {
  return request<ApiPost>(`/posts/${id}`, { method: 'PATCH', body: JSON.stringify(payload) }, getWriteToken());
}

export function createDomain(payload: ApiDomainCreate): Promise<ApiDomain> {
  return request<ApiDomain>('/domains', { method: 'POST', body: JSON.stringify(payload) }, getWriteToken());
}

export function updateDomain(id: string, payload: { bHide?: boolean }): Promise<ApiDomain> {
  return request<ApiDomain>(`/domains/${encodeURIComponent(id)}`, { method: 'PATCH', body: JSON.stringify(payload) }, getWriteToken());
}

export function trashDomain(id: string): Promise<{ id: string }> {
  return request<{ id: string }>(`/domains/${encodeURIComponent(id)}`, { method: 'DELETE' }, getWriteToken());
}

export async function listTrashedDomains(): Promise<ApiDomain[]> {
  const result = await request<{ data?: ApiDomain[] } | ApiDomain[]>('/domains/trash', {}, getWriteToken());
  return Array.isArray(result) ? result : (result.data ?? []);
}

export function restoreDomain(id: string): Promise<{ id: string }> {
  return request<{ id: string }>(`/domains/${encodeURIComponent(id)}/restore`, { method: 'POST' }, getWriteToken());
}

export function permanentlyDeleteDomain(id: string): Promise<{ id: string }> {
  return request<{ id: string }>(`/domains/${encodeURIComponent(id)}/permanent`, { method: 'DELETE' }, getWriteToken());
}

export async function revokeWriteToken(): Promise<void> {
  const id = getWriteTokenId();
  if (id !== null) await request<null>(`/tokens/${id}`, { method: 'DELETE' });
  else if (getWriteToken()) {
    const tokens = await listTokens();
    for (const token of tokens.filter(item => item.name === 'Vue frontend demo' && !item.is_revoked)) {
      await revokeToken(token.id);
    }
  }
  clearWriteToken();
}

export type ApiBooking = {
  id: number;
  post_id: number;
  post_title: string | null;
  provider_id: number;
  requester_id: number;
  status: 'pending' | 'relay';
  created_at: string;
  updated_at: string;
};

export async function listBookings(): Promise<ApiBooking[]> {
  const result = await request<{ data?: ApiBooking[] } | ApiBooking[]>('/bookings', {}, getWriteToken());
  return Array.isArray(result) ? result : (result.data ?? []);
}

export function requestBooking(postId: number): Promise<ApiBooking> {
  return request<ApiBooking>(`/posts/${postId}/bookings`, { method: 'POST' }, getWriteToken());
}

export function uploadBookingFile(bookingId: number, file: File): Promise<ApiBooking> {
  const form = new FormData();
  form.append('file', file);
  return request<ApiBooking>(`/bookings/${bookingId}/upload`, { method: 'POST', body: form }, getWriteToken());
}

export async function downloadBookingFile(bookingId: number): Promise<Blob> {
  if (!isApiConfigured()) throw new ApiError('API is not configured.', 0);
  const token = getWriteToken();
  if (!token) throw new ApiError('Sign in to download booking files.', 401);
  let response: Response;
  try {
    response = await fetch(`${configuredBase}/bookings/${bookingId}/download`, {
      headers: { Accept: 'application/octet-stream', Authorization: `Bearer ${token}` },
    });
  } catch {
    throw new ApiError('Cannot reach the API server.', 0);
  }
  if (!response.ok) {
    const payload = await response.json().catch(() => null) as ApiEnvelope<unknown> | null;
    throw new ApiError(payload?.message || `Download failed (HTTP ${response.status}).`, response.status);
  }
  return response.blob();
}
