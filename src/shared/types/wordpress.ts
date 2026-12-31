export interface AjaxResponse<T> {
  success: boolean;
  data: T;
}

export interface SyncError {
  page: string;
  message: string;
}

export interface SyncJob {
  status: 'idle' | 'running' | 'completed' | 'cancelled';
  phase: 'list' | 'import';
  database: number;
  databases: number;
  processed: number;
  total: number;
  finished: number;
  stats: {
    imported: number;
    updated: number;
    deleted: number;
    failed: number;
    aborted: number;
    errors: SyncError[];
  };
}

export interface PluginState {
  configured: boolean;
  imported: number;
  published: number;
  last_sync: string;
  next_run: string;
  schedule_late: boolean;
  job: SyncJob;
  job_finished: string;
  /** Another process is working on the job. */
  busy?: boolean;
}

export interface NotionToWpConfig {
  ajax_url: string;
  nonce: string;
  state: PluginState;
  templates: Record<string, Record<string, string>>;
  i18n: Record<string, string>;
}

declare global {
  interface Window {
    notionToWp: NotionToWpConfig;
    katex?: {
      render: (
        expression: string,
        element: HTMLElement,
        options?: Record<string, unknown>
      ) => void;
    };
    mermaid?: {
      initialize: (config: Record<string, unknown>) => void;
      render: (id: string, diagram: string) => Promise<{ svg: string }>;
    };
    ntwp_katex_fallback?: { url: string };
    ntwp_mhchem_fallback?: { url: string };
    ntwp_mermaid_fallback?: { url: string };
  }
}
