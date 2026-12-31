import type { AjaxResponse } from '../types/wordpress';

/** A request the server refused. `field` is the ID of the input to correct. */
export class RequestError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly field = ''
  ) {
    super(message);
    this.name = 'RequestError';
  }
}

/** Translated text with %1$s, %2$s … replaced. */
export function t(key: string, ...values: (string | number)[]): string {
  const text = window.notionToWp.i18n[key] ?? key;
  return text.replace(/%(\d)\$s/g, (match, index: string) =>
    String(values[Number(index) - 1] ?? match)
  );
}

/** Call an admin-ajax action and return its data. Throws RequestError. */
export async function post<T>(
  action: string,
  data: Record<string, string> | FormData = {},
  timeout = 30000
): Promise<T> {
  const body = data instanceof FormData ? data : new FormData();
  if (!(data instanceof FormData)) {
    Object.entries(data).forEach(([key, value]) => body.set(key, value));
  }
  body.set('action', `notion_to_wordpress_${action}`);
  body.set('nonce', window.notionToWp.nonce);

  const controller = new AbortController();
  const timer = window.setTimeout(() => controller.abort(), timeout);
  let status = 0;
  let result: AjaxResponse<unknown> | null = null;
  try {
    const response = await fetch(window.notionToWp.ajax_url, {
      method: 'POST',
      credentials: 'same-origin',
      body,
      signal: controller.signal,
    });
    status = response.status;
    result = (await response.json()) as AjaxResponse<unknown>;
  } catch {
    // Offline, timed out, or an error page instead of JSON.
  } finally {
    window.clearTimeout(timer);
  }

  if (result?.success) {
    return result.data as T;
  }
  const error = (result?.data ?? {}) as { message?: string; field?: string };
  // WordPress answers "0" or "-1" when the login has expired.
  const expired = typeof result === 'number' && status > 0;
  const reason = expired ? 'session_expired' : 'request_failed';
  throw new RequestError(error.message ?? t(reason), status, error.field);
}
