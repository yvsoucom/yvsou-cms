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

export type ApiLogin = {
  token_type: 'Bearer';
  access_token: string;
  user: ApiUser;
};

const configuredBase = (import.meta.env.VITE_API_BASE_URL ?? '').trim().replace(/\/$/, '');
const TOKEN_KEY = 'yvsou-cms-api-token';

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
}

export class ApiError extends Error {
  constructor(message: string, public readonly status: number, public readonly details?: unknown) {
    super(message);
    this.name = 'ApiError';
  }
}

async function request<T>(path: string, init: RequestInit = {}, authenticated = true): Promise<T> {
  if (!isApiConfigured()) {
    throw new ApiError('Set VITE_API_BASE_URL to connect this demo to a YVSOU-CMS server.', 0);
  }

  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  if (init.body && !headers.has('Content-Type')) headers.set('Content-Type', 'application/json');
  const token = authenticated ? getApiToken() : null;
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
  const result = await request<{ data?: ApiPost[] } | ApiPost[]>('/posts', {}, false);
  return Array.isArray(result) ? result : (result.data ?? []);
}

export async function listDomains(): Promise<ApiDomain[]> {
  const result = await request<{ data?: ApiDomain[] } | ApiDomain[]>('/domains', {}, false);
  return Array.isArray(result) ? result : (result.data ?? []);
}

export async function listUsers(): Promise<ApiUser[]> {
  const result = await request<{ data?: ApiUser[] } | ApiUser[]>('/users');
  return Array.isArray(result) ? result : (result.data ?? []);
}
