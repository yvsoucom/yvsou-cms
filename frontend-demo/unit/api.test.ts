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

  it('treats HTTP 204 as a successful empty response', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(new Response(null, { status: 204 }));
    const api = await import('../src/api');

    await expect(api.logout()).resolves.toBeNull();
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
});
