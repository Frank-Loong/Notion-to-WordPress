import type {
  HistoryEntry,
  PluginState,
  RecentPost,
  SyncJob,
  SyncPreview,
} from '../shared/types/wordpress';
import { post, RequestError, t } from '../shared/utils/ajax';
import { all, busy, byId, confirm, icon, onPress, toast } from './dom';
import { showTab } from './tabs';

const POLL_MS = 1500;
const MAX_BACKOFF_MS = 30000;
/** One step works for 15 seconds, plus the page it is on. */
const STEP_TIMEOUT_MS = 180000;

let state: PluginState = window.foldship.state;
let driving = false;
let cancelling = false;

const sleep = (ms: number) =>
  new Promise(resolve => window.setTimeout(resolve, ms));

const number = (value: number) => value.toLocaleString(window.foldship.locale);

/** "3 minutes ago", "in 7 minutes". */
export function relativeTime(timestamp: number): string {
  const seconds = timestamp - Date.now() / 1000;
  if (Math.abs(seconds) < 60) return t(seconds < 0 ? 'just_now' : 'soon');
  const [unit, size] = (
    [
      ['day', 86400],
      ['hour', 3600],
      ['minute', 60],
    ] as const
  ).find(([, length]) => Math.abs(seconds) >= length)!;
  return new Intl.RelativeTimeFormat(window.foldship.locale).format(
    Math.trunc(seconds / size),
    unit
  );
}

const absoluteTime = (timestamp: number) =>
  new Date(timestamp * 1000).toLocaleString(window.foldship.locale, {
    dateStyle: 'medium',
    timeStyle: 'short',
  });

// ==================== Display ====================

type Outcome = 'completed' | 'cancelled' | 'errors' | 'aborted';

function outcome(entry: Pick<HistoryEntry, 'status' | 'stats'>): Outcome {
  if (entry.status === 'cancelled') return 'cancelled';
  if (entry.stats.aborted > 0) return 'aborted';
  return entry.stats.failed > 0 ? 'errors' : 'completed';
}

const BADGES: Record<string, [string, string]> = {
  ready: ['is-blue', 'sync'],
  running: ['is-blue is-spinning', 'sync'],
  completed: ['is-green', 'check'],
  cancelled: ['is-gray', 'stop'],
  errors: ['is-orange', 'alert'],
  aborted: ['is-red', 'alert'],
};

function summary(stats: HistoryEntry['stats']): string {
  const parts = (['imported', 'updated', 'deleted', 'failed'] as const)
    .filter(key => stats[key] > 0)
    .map(key => t(key, number(stats[key])));
  if (stats.aborted > 0) parts.push(t('aborted'));
  return parts.join(' · ') || t('no_changes');
}

function describeProgress(job: SyncJob): string {
  if (cancelling) return t('cancelling');
  const importing = job.phase === 'import' && job.total > 0;
  const parts = [
    importing
      ? t('progress', Math.min(job.processed + 1, job.total), job.total)
      : t('listing'),
  ];
  if (job.databases > 1) parts.push(t('database', job.database, job.databases));
  return `${parts.join(' · ')}\n${t('background')}`;
}

function renderStatus(): void {
  const { job } = state;
  const running = job.status === 'running';
  let result = 'ready';
  let text = t('status_ready_text');
  if (running) {
    result = 'running';
    text = describeProgress(job);
  } else if (job.finished > 0) {
    result = outcome(job as SyncJob & { status: 'completed' });
    text = summary(job.stats);
    if (result === 'aborted') text = job.stats.errors[0]?.message ?? text;
    if (result === 'errors') text = t('status_retry');
  }

  const [style, glyph] = BADGES[result];
  const badge = byId('foldship-status-badge');
  if (!badge.classList.contains(style.split(' ')[0]) || !running) {
    badge.replaceChildren(icon(glyph));
  }
  badge.className = `foldship-badge ${style}`;
  byId('foldship-status').dataset.result = result;
  byId('foldship-status-title').textContent = t(
    `status_${result}`,
    number(job.stats.failed)
  );
  byId('foldship-status-text').textContent = text;

  const bar = byId<HTMLProgressElement>('foldship-progress');
  const voyage = byId('foldship-voyage');
  const importing = running && job.phase === 'import' && job.total > 0;
  voyage.hidden = !running;
  voyage.style.setProperty(
    '--done',
    String(importing ? job.processed / job.total : 0)
  );
  if (importing) {
    bar.max = job.total;
    bar.value = job.processed;
  } else {
    bar.removeAttribute('value');
  }
  byId('foldship-sync-smart').hidden = running;
  byId('foldship-sync-cancel').hidden = !running;

  const errors = byId<HTMLDetailsElement>('foldship-errors');
  errors.hidden = running || result === 'aborted' || !job.stats.errors.length;
  errors.querySelector('ul')!.replaceChildren(
    ...job.stats.errors.map(error => {
      const item = document.createElement('li');
      const page = document.createElement('strong');
      page.textContent = error.page;
      item.append(page, ` ${error.message}`);
      return item;
    })
  );
}

function recentRow(post: RecentPost): HTMLLIElement {
  const row = document.createElement('li');
  const text = document.createElement('span');
  const title = document.createElement('a');
  const details = document.createElement('span');
  const notion = document.createElement('a');
  row.className = 'foldship-row';
  text.className = 'foldship-row-text';
  title.className = 'foldship-label';
  title.href = post.url;
  title.textContent = post.title || t('untitled');
  details.className = 'foldship-help';
  details.textContent = [post.status, relativeTime(post.time)]
    .filter(Boolean)
    .join(' · ');
  notion.className = 'foldship-icon-button';
  notion.href = post.notion;
  notion.title = t('open_in_notion');
  notion.setAttribute('aria-label', `${t('open_in_notion')}: ${post.title}`);
  notion.append(icon('external'));
  [title, notion].forEach(link => {
    link.target = '_blank';
    link.rel = 'noopener';
  });
  text.append(title, details);
  row.append(text, notion);
  return row;
}

function historyRow(entry: HistoryEntry): HTMLLIElement {
  const [style, glyph] = BADGES[outcome(entry)];
  const row = document.createElement('li');
  const badge = document.createElement('span');
  const text = document.createElement('span');
  const label = document.createElement('span');
  const trigger = document.createElement('span');
  const time = document.createElement('time');
  row.className = 'foldship-row';
  badge.className = `foldship-badge ${style}`;
  badge.append(icon(glyph));
  text.className = 'foldship-row-text';
  label.className = 'foldship-label';
  label.textContent = summary(entry.stats);
  trigger.className = 'foldship-help';
  trigger.textContent = t(`trigger_${entry.trigger}`);
  text.append(label, trigger);
  time.textContent = relativeTime(entry.time);
  time.title = absoluteTime(entry.time);
  row.append(badge, text, time);
  return row;
}

export function render(next: PluginState = state): void {
  state = next;
  byId('foldship-setup').hidden = state.configured;
  byId('foldship-status').hidden = !state.configured;
  byId('foldship-full').hidden = !state.configured;
  byId('foldship-schedule-late').hidden = !state.schedule_late;
  document.querySelector<HTMLElement>('.foldship-stats')!.hidden =
    !state.configured && state.imported === 0;
  if (state.configured) renderStatus();

  all('[data-count]').forEach(element => {
    element.textContent = number(
      state[element.dataset.count as 'imported' | 'published']
    );
  });
  all('[data-time]').forEach(element => {
    const name = element.dataset.time as 'last_sync' | 'next_run';
    const time = state[name];
    element.textContent = time
      ? relativeTime(
          name === 'next_run' ? Math.max(time, Date.now() / 1000) : time
        )
      : t(name === 'next_run' ? 'off' : 'never');
    element.title = time ? absoluteTime(time) : '';
  });

  byId('foldship-drafts').hidden =
    !state.configured ||
    state.job.status === 'running' ||
    state.imported === 0 ||
    state.drafts < state.imported;

  const recent = byId('foldship-recent');
  recent.hidden = state.recent.length === 0;
  recent.querySelector('ul')!.replaceChildren(...state.recent.map(recentRow));

  const history = byId('foldship-history');
  history.hidden = state.history.length === 0;
  history
    .querySelector('ul')!
    .replaceChildren(...state.history.slice(0, 6).map(historyRow));
}

/** List what the next sync would do. */
function renderPreview(preview: SyncPreview): void {
  const { create, update, check, pages } = preview;
  const box = byId('foldship-preview');
  const parts = [
    create > 0 ? t('imported', number(create)) : '',
    update > 0 ? t('preview_updates', number(update)) : '',
    check > 0 ? t('preview_checks', number(check)) : '',
  ].filter(Boolean);
  const summary = [
    create + update > 0 || !preview.complete ? '' : t('preview_none'),
    parts.join(' · '),
    preview.complete ? '' : t('preview_partial'),
  ];
  box.hidden = false;
  box.querySelector('p')!.textContent = summary.filter(Boolean).join(' ');
  const rows = pages.map(({ title, action, status }) => {
    const row = document.createElement('li');
    const name = document.createElement('span');
    const result = document.createElement('span');
    name.textContent = title;
    result.textContent = [t(`preview_${action}`), status]
      .filter(Boolean)
      .join(' · ');
    row.append(name, result);
    return row;
  });
  const more = create + update - pages.length;
  if (more > 0) {
    const row = document.createElement('li');
    row.textContent = t('preview_more', number(more));
    rows.push(row);
  }
  box.querySelector('ul')!.replaceChildren(...rows);
}

// ==================== Running a sync ====================

/** Show progress while a step runs. */
async function watch(): Promise<void> {
  while (driving) {
    await sleep(POLL_MS);
    if (!driving) return;
    try {
      const next = await post<PluginState>('get_state');
      if (driving && next.job.status === 'running') render(next);
    } catch {
      // The step reports connection problems.
    }
  }
}

/** Continue the job until it is done. WP-Cron does the same when the page is closed. */
async function drive(): Promise<void> {
  if (driving) return;
  driving = true;
  void watch();
  let backoff = 2000;
  try {
    for (;;) {
      let next: PluginState;
      try {
        next = await post<PluginState>('sync_step', {}, STEP_TIMEOUT_MS);
        backoff = 2000;
      } catch (error) {
        if (error instanceof RequestError && error.status === 403) throw error;
        // The server cut the request off. The job is stored, so go on from there.
        byId('foldship-status-text').textContent = t('waiting');
        await sleep(backoff);
        backoff = Math.min(backoff * 2, MAX_BACKOFF_MS);
        continue;
      }
      if (next.job.status !== 'running') {
        driving = false;
        render(next);
        return;
      }
      render(next);
      if (next.busy) await sleep(POLL_MS);
    }
  } catch (error) {
    toast((error as Error).message, 'error');
  } finally {
    driving = false;
    cancelling = false;
  }
}

/** Start a sync and stay with it until it is done. */
export async function startSync(full = false): Promise<void> {
  if (driving) return;
  byId('foldship-preview').hidden = true;
  render(await post<PluginState>('manual_sync', { full: full ? '1' : '0' }));
  byId('foldship-sync-cancel').focus();
  await drive();
}

export function initSync(hasUnsavedChanges: () => boolean): void {
  const start = async (full: boolean) => {
    if (hasUnsavedChanges()) throw new Error(t('save_first'));
    if (full && !(await confirm('full'))) return;
    window.scrollTo({ top: 0, behavior: 'smooth' });
    await startSync(full);
  };
  onPress('foldship-sync-smart', () => start(false));
  onPress('foldship-sync-full', () => start(true));
  byId('foldship-open-fields').addEventListener('click', () =>
    showTab('mapping')
  );

  onPress('foldship-sync-preview', async () => {
    if (hasUnsavedChanges()) throw new Error(t('save_first'));
    renderPreview(await post<SyncPreview>('preview_sync', {}, STEP_TIMEOUT_MS));
  });

  const cancel = byId<HTMLButtonElement>('foldship-sync-cancel');
  cancel.addEventListener('click', () => {
    cancelling = true;
    render();
    void busy(cancel, async () => {
      try {
        const next = await post<PluginState>('cancel_sync');
        if (next.job.status !== 'running') render(next);
      } catch (error) {
        cancelling = false;
        throw error;
      }
    });
  });

  render();
  // Keeps "3 minutes ago" true.
  window.setInterval(() => {
    if (!driving && !document.hidden) render();
  }, 30000);
  if (state.job.status === 'running') void drive();
}
