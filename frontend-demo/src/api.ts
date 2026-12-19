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
  domain_ids?: string[];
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

const runtimeApiBase = typeof window !== 'undefined' ? window.YVSOU_CMS_CONFIG?.apiBaseUrl : undefined;
const configuredBase = (runtimeApiBase ?? import.meta.env.VITE_API_BASE_URL ?? '/api/v1').trim().replace(/\/$/, '');
const TOKEN_KEY = 'yvsou-cms-api-token';

export function isApiConfigured(): boolean {
  return configuredBase.length > 0;
}

export function getApiToken(): string | null {
  try {
    return sessionStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function saveApiToken(token: string): void {
  try {
    sessionStorage.setItem(TOKEN_KEY, token);
    // Do not retain bearer credentials across browser sessions.
    localStorage.removeItem(TOKEN_KEY);
  } catch {
    throw new Error('The browser session cannot securely store this API session. Check browser storage settings.');
  }
}

export function clearApiToken(): void {
  try {
    sessionStorage.removeItem(TOKEN_KEY);
  } catch {
    // Continue clearing legacy persistent credentials if session storage is unavailable.
  }
  // Remove persistent bearer tokens and legacy keys left by earlier clients.
  try {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem('yvsou-cms-write-token-v2');
    localStorage.removeItem('yvsou-cms-write-token-id-v2');
    localStorage.removeItem('yvsou-cms-write-token');
    localStorage.removeItem('yvsou-cms-write-token-id');
  } catch {
    // Storage can be unavailable in restricted browser contexts.
  }
}


export class ApiError extends Error {
  constructor(message: string, public readonly status: number, public readonly details?: unknown) {
    super(message);
    this.name = 'ApiError';
  }
}

async function request<T>(path: string, init: RequestInit = {}, authToken: string | null | undefined = undefined): Promise<T> {
  if (!isApiConfigured()) {
    throw new ApiError('Set apiBaseUrl in config.js or VITE_API_BASE_URL to connect the Vue frontend to a YVSOU-CMS server.', 0);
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



export function logout(): Promise<null> {
  return request<null>('/auth/logout', { method: 'POST' });
}

async function listSimplePaginated<T>(path: string, baseParams: URLSearchParams = new URLSearchParams()): Promise<T[]> {
  const records: T[] = [];
  let page = 1;

  while (true) {
    const params = new URLSearchParams(baseParams);
    params.set('page', String(page));
    const separator = path.includes('?') ? '&' : '?';
    const result = await publicRequest<{
      data?: T[];
      next_page_url?: string | null;
    } | T[]>(`${path}${separator}${params.toString()}`);

    if (Array.isArray(result)) {
      records.push(...result);
      break;
    }

    const items = result.data ?? [];
    records.push(...items);
    if (!items.length || !result.next_page_url) break;
    page += 1;
  }

  return records;
}

export function listPosts(): Promise<ApiPost[]> {
  return listSimplePaginated<ApiPost>('/posts');
}

export function searchPosts(query: string): Promise<ApiPost[]> {
  const params = new URLSearchParams({ q: query, per_page: '30' });
  return listSimplePaginated<ApiPost>('/search', params);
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
      next_page_url?: string | null;
    } | ApiDomain[]>(`/domains?${params.toString()}`);

    if (Array.isArray(result)) {
      domains.push(...result);
      break;
    }

    const items = result.data ?? [];
    domains.push(...items);
    const hasNextPage = result.last_page !== undefined
      ? page < result.last_page
      : Boolean(result.next_page_url);
    if (!items.length || !hasNextPage) break;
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

export function listTrashedDomains(): Promise<ApiDomain[]> {
  return listPaginated<ApiDomain>('/domains/trash');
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
  status: 'pending' | 'relay' | 'cancelled' | 'rejected';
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

export function cancelBooking(bookingId: number): Promise<ApiBooking> {
  return request<ApiBooking>(`/bookings/${bookingId}/cancel`, { method: 'PATCH' });
}

export function rejectBooking(bookingId: number): Promise<ApiBooking> {
  return request<ApiBooking>(`/bookings/${bookingId}/reject`, { method: 'PATCH' });
}

export function requestBooking(postId: number): Promise<ApiBooking> {
  return request<ApiBooking>(`/posts/${postId}/bookings`, { method: 'POST' });
}

export function uploadBookingFile(bookingId: number, file: File): Promise<ApiBooking> {
  const form = new FormData();
  form.append('file', file);
  return request<ApiBooking>(`/bookings/${bookingId}/upload`, { method: 'POST', body: form });
}

export function downloadBookingFile(bookingId: number): Promise<Blob> {
  return downloadAuthenticatedBlob(`/bookings/${bookingId}/download`, 'Booking download failed');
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
      next_page_url?: string | null;
    } | T[]>(`${path}${separator}${params.toString()}`);

    if (Array.isArray(result)) {
      records.push(...result);
      break;
    }

    const items = result.data ?? [];
    records.push(...items);
    const hasNextPage = result.last_page !== undefined
      ? page < result.last_page
      : Boolean(result.next_page_url);
    if (!items.length || !hasNextPage) break;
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

// -----------------------------------------------------------------------------
// Additional first-party API resources. These functions mirror routes/api_v1.php;
// authorization and business rules remain enforced by Laravel.
export type ApiFile = {
  id: number;
  download_name: string;
  extension: string;
  size?: number;
};

export type ApiNotification = {
  msgid: number;
  msg_content?: string;
  msg_handled?: number;
  dtime?: string;
  [key: string]: unknown;
};

export type ApiMessage = {
  msgid: number;
  msg_content?: string;
  from_userid?: number;
  to_userid?: number;
  msg_handled?: number;
  dtime?: string;
  [key: string]: unknown;
};

export type ApiComment = {
  id: number;
  postid: number;
  comment_content: string;
  comment_date?: string;
  comment_parent?: number | null;
  post_title?: string | null;
  comment_approved?: number;
};

export type ApiTokenRecord = {
  id: number;
  name: string;
  type?: string;
  scopes: string[];
  ip?: string | null;
  last_used_at?: string | null;
  expires_at?: string | null;
  is_revoked: boolean;
  created_at?: string;
};

export type ApiUsageRecord = {
  id: number;
  request_id: string;
  user_id: number | null;
  method: string;
  route: string;
  status_code: number;
  ip: string | null;
  user_agent?: string | null;
  duration_ms: number | null;
  created_at: string;
};

export type ApiIssuedToken = {
  id: number;
  token_type: 'Bearer';
  access_token: string;
  name: string;
  scopes: string[];
  expires_in_days: number;
};

export type ApiMailSettings = {
  host?: string | null;
  port?: number | null;
  encryption?: 'tls' | 'ssl' | null;
  username?: string | null;
  from_address?: string | null;
  from_name?: string | null;
  has_password: boolean;
};

export type ApiMailSettingsUpdate = {
  host?: string | null;
  port?: number | null;
  encryption?: 'tls' | 'ssl' | null;
  username?: string | null;
  password?: string | null;
  from_address?: string | null;
  from_name?: string | null;
};

export type ApiCustomPageSettings = {
  locale: string;
  pages: { about: string; contact: string; terms: string; privacy: string };
};

export type ApiCustomPageSettingsUpdate = ApiCustomPageSettings['pages'];

export function getCustomPageSettings(): Promise<ApiCustomPageSettings> {
  return request<ApiCustomPageSettings>('/admin/settings/pages');
}

export function updateCustomPageSettings(payload: ApiCustomPageSettingsUpdate): Promise<ApiCustomPageSettings> {
  return request<ApiCustomPageSettings>('/admin/settings/pages', {
    method: 'PUT',
    body: JSON.stringify(payload),
  });
}

export function getMailSettings(): Promise<ApiMailSettings> {
  return request<ApiMailSettings>('/admin/settings/mail');
}

export function updateMailSettings(payload: ApiMailSettingsUpdate): Promise<ApiMailSettings> {
  return request<ApiMailSettings>('/admin/settings/mail', {
    method: 'PUT',
    body: JSON.stringify(payload),
  });
}

export function createUser(payload: { name: string; alias_name?: string; email: string; password: string }): Promise<ApiUser> {
  return request<ApiUser>('/users', { method: 'POST', body: JSON.stringify(payload) });
}

export function updateUser(id: number, payload: { name?: string; alias_name?: string; email?: string; password?: string; role?: string }): Promise<ApiUser> {
  return request<ApiUser>(`/users/${id}`, { method: 'PATCH', body: JSON.stringify(payload) });
}

export function deleteUser(id: number): Promise<{ id: number }> {
  return request<{ id: number }>(`/users/${id}`, { method: 'DELETE' });
}

export async function listApiUsage(): Promise<ApiUsageRecord[]> {
  const records: ApiUsageRecord[] = [];
  let page = 1;

  while (true) {
    const params = new URLSearchParams({ page: String(page), per_page: '100' });
    const result = await request<{
      data?: ApiUsageRecord[];
      next_page_url?: string | null;
    }>(`/admin/api-usage?${params.toString()}`);

    const items = result.data ?? [];
    records.push(...items);
    if (!items.length || !result.next_page_url) break;
    page += 1;
  }

  return records;
}

export function listApiTokens(): Promise<ApiTokenRecord[]> {
  return listPaginated<ApiTokenRecord>('/tokens');
}

export function createApiToken(payload: { name: string; scopes: string[]; expires_in_days?: number }): Promise<ApiIssuedToken> {
  return request<ApiIssuedToken>('/tokens', { method: 'POST', body: JSON.stringify(payload) });
}

export function revokeApiToken(id: number): Promise<{ id: number }> {
  return request<{ id: number }>(`/tokens/${id}`, { method: 'DELETE' });
}

export function listFiles(): Promise<ApiFile[]> {
  return listPaginated<ApiFile>('/files');
}

export function uploadFile(file: File): Promise<ApiFile> {
  const form = new FormData();
  form.append('file', file);
  return request<ApiFile>('/files', { method: 'POST', body: form });
}

export async function downloadFile(id: number): Promise<Blob> {
  return downloadAuthenticatedBlob(`/files/${id}`, 'File download failed');
}

export function deleteFile(id: number): Promise<{ id: number }> {
  return request<{ id: number }>(`/files/${id}`, { method: 'DELETE' });
}

export function listNotifications(): Promise<ApiNotification[]> {
  return listPaginated<ApiNotification>('/notifications');
}

export function unreadNotificationCount(): Promise<{ unread_count: number }> {
  return request<{ unread_count: number }>('/notifications/unread-count');
}

export function markNotificationRead(id: number): Promise<{ id: number }> {
  return request<{ id: number }>(`/notifications/${id}/read`, { method: 'PATCH' });
}

export function listMessages(): Promise<ApiMessage[]> {
  return listPaginated<ApiMessage>('/messages');
}

export function sendMessage(payload: { to_userid: number; message: string; lang?: number }): Promise<ApiMessage> {
  return request<ApiMessage>('/messages', { method: 'POST', body: JSON.stringify(payload) });
}

export function markMessageRead(id: number): Promise<ApiMessage> {
  return request<ApiMessage>(`/messages/${id}/read`, { method: 'PATCH' });
}

export function deleteMessage(id: number): Promise<{ id: number }> {
  return request<{ id: number }>(`/messages/${id}`, { method: 'DELETE' });
}

export function listComments(): Promise<ApiComment[]> {
  return listPaginated<ApiComment>('/comments');
}

export function listModerationComments(): Promise<ApiComment[]> {
  return listPaginated<ApiComment>('/comments/moderation');
}

export function createComment(payload: { postid: number; comment_content: string; comment_parent?: number }): Promise<ApiComment> {
  return request<ApiComment>('/comments', { method: 'POST', body: JSON.stringify(payload) });
}

export function updateComment(id: number, payload: { comment_content?: string; comment_parent?: number }): Promise<ApiComment> {
  return request<ApiComment>(`/comments/${id}`, { method: 'PATCH', body: JSON.stringify(payload) });
}

export function deleteComment(id: number): Promise<{ id: number }> {
  return request<{ id: number }>(`/comments/${id}`, { method: 'DELETE' });
}

export function approveComment(id: number): Promise<ApiComment> {
  return request<ApiComment>(`/comments/${id}/approve`, { method: 'PATCH' });
}

export function rejectComment(id: number): Promise<ApiComment> {
  return request<ApiComment>(`/comments/${id}/reject`, { method: 'PATCH' });
}

async function downloadAuthenticatedBlob(path: string, failureLabel: string): Promise<Blob> {
  if (!isApiConfigured()) throw new ApiError('API is not configured.', 0);
  const token = getApiToken();
  if (!token) throw new ApiError('Sign in to download files.', 401);

  let response: Response;
  try {
    response = await fetch(`${configuredBase}${path}`, {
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
    throw new ApiError(payload?.message || `${failureLabel} (HTTP ${response.status}).`, response.status, payload?.error);
  }

  return response.blob();
}

