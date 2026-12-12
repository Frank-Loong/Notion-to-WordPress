import { AjaxError, extractErrorMessage, post } from './ajax';

describe('ajax helper', () => {
  beforeEach(() => {
    window.notionToWp = {
      ajax_url: '/wp-admin/admin-ajax.php',
      nonce: 'test-nonce-123',
      version: '2.0.0',
      i18n: {},
    };
  });

  test('sends action and nonce via URLSearchParams', async () => {
    const fetchMock = jest.fn().mockResolvedValue({
      ok: true,
      status: 200,
      text: async () => JSON.stringify({ success: true, data: { ok: 1 } }),
    });
    (global as any).fetch = fetchMock;

    const result = await post('notion_to_wordpress_get_stats', { foo: 'bar' });

    expect(result.data).toEqual({ success: true, data: { ok: 1 } });
    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe('/wp-admin/admin-ajax.php');
    const body = (init as RequestInit).body as URLSearchParams;
    expect(body.get('action')).toBe('notion_to_wordpress_get_stats');
    expect(body.get('nonce')).toBe('test-nonce-123');
    expect(body.get('foo')).toBe('bar');
  });

  test('throws AjaxError and extracts backend message on non-2xx', async () => {
    (global as any).fetch = jest.fn().mockResolvedValue({
      ok: false,
      status: 400,
      text: async () =>
        JSON.stringify({ success: false, data: { message: '配置无效' } }),
    });

    await expect(post('notion_to_wordpress_save_settings')).rejects.toThrow(
      AjaxError
    );

    try {
      await post('notion_to_wordpress_save_settings');
    } catch (error) {
      expect(extractErrorMessage(error)).toBe('配置无效');
    }
  });
});
