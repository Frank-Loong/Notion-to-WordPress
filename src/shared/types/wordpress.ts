export interface AjaxResponse<T = any> {
  success: boolean;
  data: T;
  message?: string;
}

export interface NotionToWpConfig {
  ajax_url?: string;
  nonce: string;
  version: string;
  script_nonce?: string;
  debug_mode?: boolean;
  i18n: Record<string, string>;
  adminInteractions?: {
    isInitialized: () => boolean;
  };
}

declare global {
  interface Window {
    ajaxurl?: string;
    notionToWp: NotionToWpConfig;
    NotionWpAdmin?: unknown;
    NotionWpFrontend?: unknown;
    katex?: {
      render: (
        expression: string,
        element: HTMLElement,
        options?: Record<string, unknown>
      ) => void;
    };
    mermaid?: {
      initialize: (config: Record<string, unknown>) => void;
      render: (
        id: string,
        diagram: string
      ) => Promise<{ svg: string } | string>;
    };
  }
}

export {};
