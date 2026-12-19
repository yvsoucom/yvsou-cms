/*
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: MIT
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

function jsonResponse(data: unknown, status = 200): Response {
  return new Response(JSON.stringify({
    success: status < 400,
    message: status < 400 ? 'OK' : 'Request failed',
    data: status < 400 ? data : null,
    error: status < 400 ? null : { message: 'Request failed' },
    meta: null,
  }), {
    status,
    headers: { 'content-type': 'application/json' },
  });
}

describe('Vue API client', () => {
  beforeEach(() => {
    vi.resetModules();
    vi.stubEnv('VITE_API_BASE_URL', 'http://cms.test/api/v1');
    window.localStorage.clear();
    window.sessionStorage.clear();
    vi.stubGlobal('fetch', vi.fn());
  });

  afterEach(() => {
    vi.unstubAllEnvs();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });

  it('loads all booking paginator pages rather than silently truncating history', async () => {
    const first = { id: 1, post_id: 10, post_title: 'First', provider_id: 2, requester_id: 3, status: 'pending', created_at: '2026-12-01', updated_at: '2026-12-01' };
    const second = { ...first, id: 2, post_title: 'Second' };
    const fetchMock = vi.mocked(fetch);
    fetchMock
      .mockResolvedValueOnce(jsonResponse({ data: [first], current_page: 1, last_page: 2 }))
      .mockResolvedValueOnce(jsonResponse({ data: [second], current_page: 2, last_page: 2 }));

    const api = await import('../src/api');
    const result = await api.listBookings();

    expect(result.map(item => item.id)).toEqual([1, 2]);
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(String(fetchMock.mock.calls[0][0])).toContain('page=1');
    expect(String(fetchMock.mock.calls[1][0])).toContain('page=2');
    expect(String(fetchMock.mock.calls[0][0])).toContain('per_page=100');
  });

  it('follows Laravel simple-paginator next_page_url links for posts', async () => {
    const first = { id: 10, post_title: 'First page', post_content: 'A', domain_id: '101' };
    const second = { id: 11, post_title: 'Second page', post_content: 'B', domain_ids: ['102', '103'] };
    const fetchMock = vi.mocked(fetch);
    fetchMock
      .mockResolvedValueOnce(new Response(JSON.stringify({
        success: true,
        message: 'OK',
        data: { data: [first], next_page_url: 'http://cms.test/api/v1/posts?page=2', current_page: 1 },
        error: null,
        meta: null,
      }), { status: 200, headers: { 'content-type': 'application/json' } }))
      .mockResolvedValueOnce(new Response(JSON.stringify({
        success: true,
        message: 'OK',
        data: { data: [second], next_page_url: null, current_page: 2 },
        error: null,
        meta: null,
      }), { status: 200, headers: { 'content-type': 'application/json' } }));

    const api = await import('../src/api');
    const result = await api.listPosts();

    expect(result.map(item => item.id)).toEqual([10, 11]);
    expect(result[1].domain_ids).toEqual(['102', '103']);
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(String(fetchMock.mock.calls[0][0])).toContain('page=1');
    expect(String(fetchMock.mock.calls[1][0])).toContain('page=2');
  });

  it('keeps bearer credentials in session storage, not persistent local storage', async () => {
    const api = await import('../src/api');
    api.saveApiToken('session-only-token');

    expect(api.getApiToken()).toBe('session-only-token');
    expect(window.sessionStorage.getItem('yvsou-cms-api-token')).toBe('session-only-token');
    expect(window.localStorage.getItem('yvsou-cms-api-token')).toBeNull();

    api.clearApiToken();
    expect(api.getApiToken()).toBeNull();
    expect(window.sessionStorage.getItem('yvsou-cms-api-token')).toBeNull();
  });

  it('treats HTTP 204 as a successful empty response', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(new Response(null, { status: 204 }));
    const api = await import('../src/api');

    await expect(api.logout()).resolves.toBeNull();
  });

  it('keeps privileged API usage pagination authenticated', async () => {
    const fetchMock = vi.mocked(fetch);
    fetchMock
      .mockResolvedValueOnce(jsonResponse({
        data: [{ id: 1, request_id: 'req-1', user_id: 7, method: 'GET', route: '/api/v1/posts', status_code: 200, ip: '127.0.0.1', duration_ms: 12, created_at: '2026-12-19T00:00:00Z' }],
        next_page_url: 'http://cms.test/api/v1/admin/api-usage?page=2',
      }))
      .mockResolvedValueOnce(jsonResponse({
        data: [],
        next_page_url: null,
      }));

    const api = await import('../src/api');
    api.saveApiToken('primary-test-token');
    const result = await api.listApiUsage();

    expect(result).toHaveLength(1);
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(String(fetchMock.mock.calls[0][0])).toContain('/admin/api-usage?page=1');
    expect(new Headers(fetchMock.mock.calls[0][1]?.headers).get('Authorization')).toBe('Bearer primary-test-token');
  });

  it('downloads private media as a binary blob with the current session token', async () => {
    const fetchMock = vi.mocked(fetch);
    const binary = new Uint8Array([37, 80, 68, 70]);
    fetchMock.mockResolvedValueOnce(new Response(binary, {
      status: 200,
      headers: { 'content-type': 'application/pdf' },
    }));

    const api = await import('../src/api');
    api.saveApiToken('download-session-token');
    const blob = await api.downloadFile(42);

    expect(blob.type).toBe('application/pdf');
    expect([...new Uint8Array(await blob.arrayBuffer())]).toEqual([...binary]);
    expect(String(fetchMock.mock.calls[0][0])).toContain('/files/42');
    expect(new Headers(fetchMock.mock.calls[0][1]?.headers).get('Authorization')).toBe('Bearer download-session-token');
  });

  it('surfaces structured JSON errors from protected file downloads', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse(null, 403));
    const api = await import('../src/api');
    api.saveApiToken('download-session-token');

    await expect(api.downloadFile(42)).rejects.toMatchObject({
      name: 'ApiError',
      status: 403,
      message: 'Request failed',
    });
  });

  it('reads administrator mail settings without exposing a password field', async () => {
    const fetchMock = vi.mocked(fetch);
    fetchMock.mockResolvedValueOnce(jsonResponse({
      host: 'smtp.example.test',
      port: 587,
      encryption: 'tls',
      username: 'mailer',
      from_address: 'noreply@example.test',
      from_name: 'YVSOU',
      has_password: true,
    }));
    const api = await import('../src/api');
    api.saveApiToken('admin-settings-token');

    const settings = await api.getMailSettings();

    expect(settings.host).toBe('smtp.example.test');
    expect(settings.has_password).toBe(true);
    expect('password' in settings).toBe(false);
    expect(String(fetchMock.mock.calls[0][0])).toContain('/admin/settings/mail');
  });

  it('updates mail settings using PUT and only sends a new password when supplied', async () => {
    const fetchMock = vi.mocked(fetch);
    fetchMock.mockResolvedValueOnce(jsonResponse({
      host: 'smtp.updated.example.test',
      port: 2525,
      has_password: true,
    }));
    const api = await import('../src/api');
    api.saveApiToken('admin-settings-token');

    await api.updateMailSettings({
      host: 'smtp.updated.example.test',
      port: 2525,
      password: 'new-smtp-secret',
    });

    expect(fetchMock.mock.calls[0][1]?.method).toBe('PUT');
    expect(JSON.parse(String(fetchMock.mock.calls[0][1]?.body))).toEqual({
      host: 'smtp.updated.example.test',
      port: 2525,
      password: 'new-smtp-secret',
    });
  });

  it('loads localized page configuration from the settings endpoint', async () => {
    const fetchMock = vi.mocked(fetch);
    fetchMock.mockResolvedValueOnce(jsonResponse({
      locale: 'en',
      pages: { about: 'About', contact: 'Contact', terms: 'Terms', privacy: 'Privacy' },
    }));
    const api = await import('../src/api');
    api.saveApiToken('admin-settings-token');
    const result = await api.getCustomPageSettings();
    expect(result.locale).toBe('en');
    expect(result.pages.about).toBe('About');
    expect(String(fetchMock.mock.calls[0][0])).toContain('/admin/settings/pages');
  });

  it('saves localized page configuration with PUT', async () => {
    const fetchMock = vi.mocked(fetch);
    fetchMock.mockResolvedValueOnce(jsonResponse({
      locale: 'en',
      pages: { about: 'Updated', contact: 'Contact', terms: 'Terms', privacy: 'Privacy' },
    }));
    const api = await import('../src/api');
    api.saveApiToken('admin-settings-token');
    await api.updateCustomPageSettings({
      about: 'Updated', contact: 'Contact', terms: 'Terms', privacy: 'Privacy',
    });
    expect(fetchMock.mock.calls[0][1]?.method).toBe('PUT');
    expect(JSON.parse(String(fetchMock.mock.calls[0][1]?.body))).toEqual({
      about: 'Updated', contact: 'Contact', terms: 'Terms', privacy: 'Privacy',
    });
  });

  it('reports non-JSON HTTP errors without trying to parse them as success envelopes', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(new Response('Forbidden', {
      status: 403,
      headers: { 'content-type': 'text/plain' },
    }));
    const api = await import('../src/api');

    await expect(api.currentUser()).rejects.toMatchObject({
      name: 'ApiError',
      status: 403,
    });
  });
  it('loads all pages for length-aware user and trash endpoints', async () => {
    const user = { id: 8, name: 'Editor', email: 'editor@example.test', role: 'user' };
    const domain = { domainid: '12', title: 'Archive' };
    const fetchMock = vi.mocked(fetch);
    fetchMock
      .mockResolvedValueOnce(jsonResponse({ data: [user], current_page: 1, last_page: 2 }))
      .mockResolvedValueOnce(jsonResponse({ data: [{ ...user, id: 9 }], current_page: 2, last_page: 2 }))
      .mockResolvedValueOnce(jsonResponse({ data: [domain], next_page_url: 'http://cms.test/api/v1/domains/trash?page=2' }))
      .mockResolvedValueOnce(jsonResponse({ data: [{ ...domain, domainid: '13' }], next_page_url: null }));

    const api = await import('../src/api');
    const users = await api.listUsers();
    const trashed = await api.listTrashedDomains();

    expect(users.map(item => item.id)).toEqual([8, 9]);
    expect(trashed.map(item => item.domainid)).toEqual(['12', '13']);
    expect(fetchMock).toHaveBeenCalledTimes(4);
    expect(String(fetchMock.mock.calls[1][0])).toContain('page=2');
    expect(String(fetchMock.mock.calls[3][0])).toContain('page=2');
  });

  it('follows simple-paginator pages when listing domains', async () => {
    const first = { domainid: '1', title: 'Root' };
    const second = { domainid: '1.2', title: 'Child' };
    const fetchMock = vi.mocked(fetch);
    fetchMock
      .mockResolvedValueOnce(jsonResponse({ data: [first], next_page_url: 'http://cms.test/api/v1/domains?page=2' }))
      .mockResolvedValueOnce(jsonResponse({ data: [second], next_page_url: null }));

    const api = await import('../src/api');
    const result = await api.listDomains(30);

    expect(result.map(item => item.domainid)).toEqual(['1', '1.2']);
    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(String(fetchMock.mock.calls[1][0])).toContain('page=2');
  });

});
