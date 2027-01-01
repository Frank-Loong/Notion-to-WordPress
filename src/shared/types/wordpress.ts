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

/** What a sync would do. */
export interface SyncPreview {
  /** Whether all pages were looked at. */
  complete: boolean;
  create: number;
  update: number;
  check: number;
  /** The first new and changed pages. */
  pages: { title: string; action: 'create' | 'update'; status: string }[];
}

export interface HistoryEntry {
  time: number;
  trigger: 'manual' | 'cron' | 'webhook' | 'post' | 'cli';
  status: 'completed' | 'cancelled';
  stats: Omit<SyncJob['stats'], 'errors'>;
}

/** A post that came from Notion. */
export interface RecentPost {
  title: string;
  url: string;
  notion: string;
  /** Empty for a public post. */
  status: string;
  time: number;
}

/** Times are Unix timestamps, 0 for none. */
export interface PluginState {
  configured: boolean;
  /** The key comes from wp-config.php. */
  key_fixed: boolean;
  /** Last characters of the saved key. */
  key_hint: string;
  imported: number;
  published: number;
  drafts: number;
  recent: RecentPost[];
  last_sync: number;
  next_run: number;
  schedule_late: boolean;
  job: SyncJob;
  history: HistoryEntry[];
  /** Another process is working on the job. */
  busy?: boolean;
}

/** Times are Unix timestamps, 0 for none. */
export interface WebhookState {
  token: string;
  event: number;
  refused: number;
  reason: string;
}

export interface NotionProperty {
  name: string;
  type: string;
  /** What can be chosen, for a select or status. */
  options: string[];
}

/** A database or page to choose. */
export interface NotionSource {
  id: string;
  type: 'database' | 'page';
  title: string;
  /** An emoji, or nothing. */
  icon: string;
}

export interface NotionDatabase {
  type: NotionSource['type'];
  title: string;
  properties: NotionProperty[];
}

/** A newer version, or empty strings. Only in the edition from GitHub. */
export interface PluginUpdate {
  version: string;
  url: string;
}

export interface FoldshipConfig {
  ajax_url: string;
  nonce: string;
  locale: string;
  state: PluginState;
  webhook: WebhookState;
  update?: PluginUpdate;
  i18n: Record<string, string>;
}

declare global {
  interface Window {
    foldship: FoldshipConfig;
    foldshipCode: { copy: string; copied: string };
    foldshipContent: {
      previous: string;
      next: string;
      search: string;
      more: string;
      none: string;
    };
    foldshipRender: {
      /** Where to find Mermaid: the chosen CDN first, then this site. */
      mermaid: string[];
      /** Copies on this site, for what the CDN did not deliver. */
      katex: string;
      mhchem: string;
      styles: string;
      formulaError: string;
      diagramError: string;
    };
  }
}
