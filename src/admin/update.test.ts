import { beforeEach, describe, expect, test, vi } from 'vitest';
import type { PluginUpdate } from '../shared/types/wordpress';
import { initUpdate } from './update';

const element = (id: string) => document.getElementById(id)!;

function start(update: PluginUpdate | null): void {
  document.body.innerHTML = `
    <p id="foldship-update-status"></p>
    <button id="foldship-check-update"></button>
    <a id="foldship-update" hidden></a>`;
  window.foldship = {
    ajax_url: '/wp-admin/admin-ajax.php',
    nonce: 'nonce',
    update,
    i18n: { update_none: 'Latest', update_found: 'Version %1$s is available' },
  } as unknown as typeof window.foldship;
  initUpdate();
}

describe('update check', () => {
  beforeEach(() => vi.unstubAllGlobals());

  test('offers a version that WordPress already knows', () => {
    start({ version: '9.0.0', url: '/update' });
    expect(element('foldship-update-status').textContent).toBe(
      'Version 9.0.0 is available'
    );
    expect(element('foldship-update').getAttribute('href')).toBe('/update');
    expect(element('foldship-update').hidden).toBe(false);
    expect(element('foldship-check-update').hidden).toBe(true);
  });

  test('asks when the button is pressed', async () => {
    const answer = '{"success":true,"data":{"version":"","url":""}}';
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>().mockResolvedValue(new Response(answer))
    );
    start({ version: '', url: '' });
    element('foldship-check-update').click();
    await vi.waitFor(() =>
      expect(element('foldship-update-status').textContent).toBe('Latest')
    );
    expect(element('foldship-update').hidden).toBe(true);
  });

  test('does nothing in the edition for WordPress.org', () => {
    start(null);
    element('foldship-check-update').click();
    expect(element('foldship-update-status').textContent).toBe('');
  });
});
