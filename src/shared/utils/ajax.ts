import type { AjaxResponse } from '../types/wordpress';

export class AjaxError extends Error {
  public readonly status: number;
  public readonly response?: unknown;

  constructor(message: string, status: number, response?: unknown) {
    super(message);
    this.name = 'AjaxError';
    this.status = status;
    this.response = response;
  }
}

export function getAjaxUrl(): string {
  return (
    window.notionToWp?.ajax_url || window.ajaxurl || '/wp-admin/admin-ajax.php'
  );
}

export function getNonce(): string {
  return window.notionToWp?.nonce || '';
}

function buildBody(data: Record<string, unknown>): URLSearchParams {
  const params = new URLSearchParams();
  Object.entries(data).forEach(([key, value]) => {
    if (value === undefined || value === null) return;
    if (typeof value === 'object') {
      params.append(key, JSON.stringify(value));
    } else {
      params.append(key, String(value));
    }
  });
  return params;
}

export async function post<T = AjaxResponse>(
  action: string,
  data: Record<string, unknown> = {},
  options: { timeout?: number; formData?: FormData } = {}
): Promise<{ data: T; status: number }> {
  const controller = new AbortController();
  const timeout = options.timeout ?? 30000;
  const timer = setTimeout(() => controller.abort(), timeout);

  try {
    let body: BodyInit;
    if (options.formData) {
      options.formData.set('action', action);
      if (!options.formData.has('nonce') && getNonce()) {
        options.formData.set('nonce', getNonce());
      }
      body = options.formData;
    } else {
      body = buildBody({ action, nonce: getNonce(), ...data });
    }

    const response = await fetch(getAjaxUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      body,
      signal: controller.signal,
    });

    const text = await response.text();
    let parsed: unknown;
    try {
      parsed = JSON.parse(text);
    } catch {
      parsed = text;
    }

    if (!response.ok) {
      const msg =
        (parsed as AjaxResponse<{ message?: string }>)?.data?.message ||
        (parsed as AjaxResponse)?.message ||
        `Request failed with status ${response.status}`;
      throw new AjaxError(msg, response.status, parsed);
    }

    return { data: parsed as T, status: response.status };
  } catch (err) {
    if (err instanceof DOMException && err.name === 'AbortError') {
      throw new AjaxError('请求超时', 408);
    }
    throw err;
  } finally {
    clearTimeout(timer);
  }
}

export function extractErrorMessage(
  error: unknown,
  fallback = '操作失败'
): string {
  if (error instanceof AjaxError) {
    const resp = error.response as
      | AjaxResponse<{ message?: string }>
      | undefined;
    if (typeof resp?.data === 'string') return resp.data;
    return resp?.data?.message || resp?.message || error.message || fallback;
  }
  if (error instanceof Error) {
    return error.message || fallback;
  }
  return fallback;
}
