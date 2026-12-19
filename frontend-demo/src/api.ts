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
  dictionary_id?: number;
  title?: string;
  title_lang?: number | null;
  original_title?: string;
  original_lang?: number | null;
  description?: string | null;
};

export type ApiDomainCreate = { parent_domainid: string; title: string; lang: number; description?: string };

export type ApiPermissions = {
  user: { id: number; role: string; is_admin: boolean };
  api_scopes: string[];
  domain: null | {
    id: string;
    is_owner: boolean;
    is_member: boolean;
    is_granted_user: boolean;
    is_granted_group: boolean;
    can_view: boolean;
    show_directory: boolean;
    read_directory: boolean;
    write_directory: boolean;
    add_child: boolean;
    manage_domain: boolean;
    manage_members: boolean;
    manage_permissions: boolean;
  };
};

export type ApiDomainMember = { id: number; name: string; alias_name?: string | null; name4group?: string | null };
export type ApiDomainGrant = { id: number; domainid: string; userid?: number; grant_domain?: string };
export type ApiMembershipStatus = { domain_id: string; status: number; state: 'member' | 'blocked' | 'pending' | 'not_a_member' };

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
  // Remove tokens created by older demo versions; this demo now uses one bearer token.
  localStorage.removeItem('yvsou-cms-write-token-v2');
  localStorage.removeItem('yvsou-cms-write-token-id-v2');
  localStorage.removeItem('yvsou-cms-write-token');
  localStorage.removeItem('yvsou-cms-write-token-id');
}


export class ApiError extends Error {
  constructor(message: string, public readonly status: number, public readonly details?: unknown) {
    super(message);
    this.name = 'ApiError';
  }
}

async function request<T>(path: string, init: RequestInit = {}, authToken: string | null | undefined = undefined): Promise<T> {
  if (!isApiConfigured()) {
    throw new ApiError('Set VITE_API_BASE_URL to connect the Vue frontend to a YVSOU-CMS server.', 0);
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

  if (response.status === 204) return null as T;

  const contentType = response.headers.get('content-type') ?? '';
  const payload = contentType.includes('application/json')
    ? await response.json().catch(() => null) as ApiEnvelope<T> | null
    : null;

  if (!response.ok || !payload?.success) {
    const message = payload?.message || `API request failed (HTTP ${response.status}).`;
    throw new ApiError(message, response.status, payload?.error ?? payload);
  }
  return payload.data;
}

/**
 * Public GET endpoints accept anonymous visitors. If a stored bearer token has
 * expired, retry the public read once without credentials so it cannot block
 * access to content that is already public.
 */
async function publicRequest<T>(path: string): Promise<T> {
  const token = getApiToken();
  try {
    return await request<T>(path);
  } catch (error) {
    if (!token || !(error instanceof ApiError) || error.status !== 401) throw error;
    clearApiToken();
    return request<T>(path, {}, null);
  }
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

export function currentPermissions(domainId?: string): Promise<ApiPermissions> {
  const query = domainId ? `?domain_id=${encodeURIComponent(domainId)}` : '';
  return request<ApiPermissions>(`/auth/permissions${query}`);
}


type ApiToken = { id: number; name: string; is_revoked: boolean };

export async function revokeLegacyDemoTokens(): Promise<void> {
  try {
    const result = await request<{ data?: ApiToken[] } | ApiToken[]>('/tokens');
    const tokens = Array.isArray(result) ? result : (result.data ?? []);
    for (const token of tokens.filter(item => item.name === 'Vue frontend demo' && !item.is_revoked)) {
      await request<null>(`/tokens/${token.id}`, { method: 'DELETE' });
    }
  } catch {
    // Legacy-token cleanup must not block sign-in; all current requests use the primary token.
  }
}

export function logout(): Promise<null> {
  return request<null>('/auth/logout', { method: 'POST' });
}

export async function listPosts(): Promise<ApiPost[]> {
  const result = await publicRequest<{ data?: ApiPost[] } | ApiPost[]>('/posts');
  return Array.isArray(result) ? result : (result.data ?? []);
}

export async function searchPosts(query: string): Promise<ApiPost[]> {
  const params = new URLSearchParams({ q: query, per_page: '30' });
  const result = await publicRequest<{ data?: ApiPost[] } | ApiPost[]>(`/search?${params.toString()}`);
  return Array.isArray(result) ? result : (result.data ?? []);
}

export async function listDomains(lang?: number): Promise<ApiDomain[]> {
  const domains: ApiDomain[] = [];
  let page = 1;

  // Load every page so domain search and the reconstructed hierarchy are complete.
  while (true) {
    const params = new URLSearchParams({ page: String(page) });
    if (lang) params.set('lang', String(lang));
    const result = await publicRequest<{
      data?: ApiDomain[];
      current_page?: number;
      last_page?: number;
    } | ApiDomain[]>(`/domains?${params.toString()}`);

    if (Array.isArray(result)) {
      domains.push(...result);
      break;
    }

    const items = result.data ?? [];
    domains.push(...items);
    const lastPage = result.last_page ?? page;
    if (!items.length || page >= lastPage) break;
    page += 1;
  }

  return domains;
}

export function listUsers(): Promise<ApiUser[]> {
  return listPaginated<ApiUser>('/users');
}

export function createPost(payload: { groupid: string; post_title: string; post_content: string }): Promise<ApiPost> {
  return request<ApiPost>('/posts', { method: 'POST', body: JSON.stringify(payload) });
}

export function updatePost(id: number, payload: { post_title: string; post_content: string }): Promise<ApiPost> {
  return request<ApiPost>(`/posts/${id}`, { method: 'PATCH', body: JSON.stringify(payload) });
}

export function createDomain(payload: ApiDomainCreate): Promise<ApiDomain> {
  return request<ApiDomain>('/domains', { method: 'POST', body: JSON.stringify(payload) });
}

export function updateDomain(id: string, payload: { bHide?: boolean }): Promise<ApiDomain> {
  return request<ApiDomain>(`/domains/${encodeURIComponent(id)}`, { method: 'PATCH', body: JSON.stringify(payload) });
}

export function trashDomain(id: string): Promise<{ id: string }> {
  return request<{ id: string }>(`/domains/${encodeURIComponent(id)}`, { method: 'DELETE' });
}

export async function listTrashedDomains(): Promise<ApiDomain[]> {
  const result = await request<{ data?: ApiDomain[] } | ApiDomain[]>('/domains/trash');
  return Array.isArray(result) ? result : (result.data ?? []);
}

export function restoreDomain(id: string): Promise<{ id: string }> {
  return request<{ id: string }>(`/domains/${encodeURIComponent(id)}/restore`, { method: 'POST' });
}

export function permanentlyDeleteDomain(id: string): Promise<{ id: string }> {
  return request<{ id: string }>(`/domains/${encodeURIComponent(id)}/permanent`, { method: 'DELETE' });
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
  const bookings: ApiBooking[] = [];
  let page = 1;

  // BookingController returns a Laravel paginator. Load every authorized page
  // so the frontend never silently presents a partial booking history.
  while (true) {
    const params = new URLSearchParams({ page: String(page), per_page: '100' });
    const result = await request<{
      data?: ApiBooking[];
      current_page?: number;
      last_page?: number;
    } | ApiBooking[]>(`/bookings?${params.toString()}`);

    if (Array.isArray(result)) {
      bookings.push(...result);
      break;
    }

    const items = result.data ?? [];
    bookings.push(...items);
    const lastPage = Math.max(result.last_page ?? page, page);
    if (!items.length || page >= lastPage) break;
    page += 1;
  }

  return bookings;
}

export function requestBooking(postId: number): Promise<ApiBooking> {
  return request<ApiBooking>(`/posts/${postId}/bookings`, { method: 'POST' });
}

export function uploadBookingFile(bookingId: number, file: File): Promise<ApiBooking> {
  const form = new FormData();
  form.append('file', file);
  return request<ApiBooking>(`/bookings/${bookingId}/upload`, { method: 'POST', body: form });
}

export async function downloadBookingFile(bookingId: number): Promise<Blob> {
  if (!isApiConfigured()) throw new ApiError('API is not configured.', 0);
  const token = getApiToken();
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
    const contentType = response.headers.get('content-type') ?? '';
    const payload = contentType.includes('application/json')
      ? await response.json().catch(() => null) as ApiEnvelope<unknown> | null
      : null;
    throw new ApiError(payload?.message || `Download failed (HTTP ${response.status}).`, response.status, payload?.error);
  }
  return response.blob();
}

async function listPaginated<T>(path: string): Promise<T[]> {
  const records: T[] = [];
  let page = 1;

  while (true) {
    const separator = path.includes('?') ? '&' : '?';
    const params = new URLSearchParams({ page: String(page), per_page: '100' });
    const result = await request<{
      data?: T[];
      current_page?: number;
      last_page?: number;
    } | T[]>(`${path}${separator}${params.toString()}`);

    if (Array.isArray(result)) {
      records.push(...result);
      break;
    }

    const items = result.data ?? [];
    records.push(...items);
    const lastPage = Math.max(result.last_page ?? page, page);
    if (!items.length || page >= lastPage) break;
    page += 1;
  }

  return records;
}

export function getDomainMembership(domainId: string): Promise<ApiMembershipStatus> {
  return request<ApiMembershipStatus>(`/domains/${encodeURIComponent(domainId)}/membership`);
}

export function joinDomain(domainId: string): Promise<ApiMembershipStatus> {
  return request<ApiMembershipStatus>(`/domains/${encodeURIComponent(domainId)}/membership`, { method: 'POST' });
}

export function leaveDomain(domainId: string): Promise<{ domain_id: string }> {
  return request<{ domain_id: string }>(`/domains/${encodeURIComponent(domainId)}/membership`, { method: 'DELETE' });
}

export function listDomainMembers(domainId: string): Promise<ApiDomainMember[]> {
  return listPaginated<ApiDomainMember>(`/domains/${encodeURIComponent(domainId)}/members`);
}

export function listDomainMembershipRequests(domainId: string): Promise<ApiDomainMember[]> {
  return listPaginated<ApiDomainMember>(`/domains/${encodeURIComponent(domainId)}/membership-requests`);
}

export function approveDomainMembership(domainId: string, userId: number): Promise<unknown> {
  return request(`/domains/${encodeURIComponent(domainId)}/membership-requests/${userId}/approve`, { method: 'PATCH' });
}

export function removeDomainMember(domainId: string, userId: number): Promise<unknown> {
  return request(`/domains/${encodeURIComponent(domainId)}/members/${userId}`, { method: 'DELETE' });
}

export async function listDomainGrants(domainId: string): Promise<{ users: ApiDomainGrant[]; groups: ApiDomainGrant[] }> {
  return request(`/domains/${encodeURIComponent(domainId)}/grants`);
}

export function addDomainUserGrant(domainId: string, userId: number): Promise<unknown> {
  return request(`/domains/${encodeURIComponent(domainId)}/grants`, { method: 'POST', body: JSON.stringify({ type: 'user', user_id: userId }) });
}

export function addDomainGroupGrant(domainId: string, groupId: string): Promise<unknown> {
  return request(`/domains/${encodeURIComponent(domainId)}/grants`, { method: 'POST', body: JSON.stringify({ type: 'group', group_id: groupId }) });
}

export function removeDomainGrant(domainId: string, type: 'user' | 'group', grantId: number): Promise<unknown> {
  return request(`/domains/${encodeURIComponent(domainId)}/grants/${type}/${grantId}`, { method: 'DELETE' });
}
