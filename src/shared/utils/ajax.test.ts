import { beforeEach, describe, expect, test, vi } from 'vitest';
import { post, RequestError, t } from './ajax';

const respond = (status: number, body: string) =>
  vi.fn<typeof fetch>().mockResolvedValue(new Response(body, { status }));

describe('ajax helper', () => {
  beforeEach(() => {
    window.notionToWp = {
      ajax_url: '/wp-admin/admin-ajax.php',
      nonce: 'test-nonce-123',
      i18n: {
        progress: '第 %1$s 页，共 %2$s 页',
        request_failed: '请求失败',
        session_expired: '登录已过期',
      },
    } as unknown as typeof window.notionToWp;
  });

  test('sends action, nonce and data, and returns the data', async () => {
    const fetchMock = respond(200, '{"success":true,"data":{"ok":1}}');
    vi.stubGlobal('fetch', fetchMock);

    await expect(post('get_stats', { foo: 'bar' })).resolves.toEqual({ ok: 1 });

    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe('/wp-admin/admin-ajax.php');
    const body = init!.body as FormData;
    expect(body.get('action')).toBe('notion_to_wordpress_get_stats');
    expect(body.get('nonce')).toBe('test-nonce-123');
    expect(body.get('foo')).toBe('bar');
  });

  test('keeps the fields of a submitted form', async () => {
    const fetchMock = respond(200, '{"success":true,"data":null}');
    vi.stubGlobal('fetch', fetchMock);
    const form = new FormData();
    form.append('field_mapping[title]', '标题');

    await post('save_settings', form);

    const body = fetchMock.mock.calls[0][1]!.body as FormData;
    expect(body.get('field_mapping[title]')).toBe('标题');
    expect(body.get('action')).toBe('notion_to_wordpress_save_settings');
  });

  test('reports the message and the field of a refused request', async () => {
    vi.stubGlobal(
      'fetch',
      respond(
        400,
        '{"success":false,"data":{"message":"配置无效","field":"custom_cdn_url"}}'
      )
    );
    const error = await post('save_settings').catch(
      (reason: unknown) => reason
    );
    expect(error).toBeInstanceOf(RequestError);
    expect(error).toMatchObject({
      message: '配置无效',
      status: 400,
      field: 'custom_cdn_url',
    });
  });

  test.each([
    ['an expired login', 400, '0', '登录已过期'],
    ['an HTML error page', 502, '<html>', '请求失败'],
  ])('explains %s', async (_case, status, body, message) => {
    vi.stubGlobal('fetch', respond(status, body));
    await expect(post('get_stats')).rejects.toThrow(message);
  });

  test('explains a failed connection', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError()));
    await expect(post('get_stats')).rejects.toMatchObject({
      message: '请求失败',
      status: 0,
    });
  });

  test('fills in translated texts', () => {
    expect(t('progress', 3, 12)).toBe('第 3 页，共 12 页');
  });
});
