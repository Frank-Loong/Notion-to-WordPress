import type { PluginState, SyncJob } from '../shared/types/wordpress';
import { post, RequestError, t } from '../shared/utils/ajax';
import { byId, toast } from './dom';

const POLL_MS = 1500;
const MAX_BACKOFF_MS = 30000;
/** One step works for 15 seconds, plus the page it is on. */
const STEP_TIMEOUT_MS = 180000;

let driving = false;
let cancelling = false;

const sleep = (ms: number) =>
  new Promise(resolve => window.setTimeout(resolve, ms));

export function render(state: PluginState): void {
  byId('ntwp-setup').hidden = state.configured;
  byId('ntwp-sync').hidden = !state.configured;
  byId('ntwp-schedule-late').hidden = !state.schedule_late;
  document.querySelectorAll<HTMLElement>('[data-stat]').forEach(element => {
    const key = element.dataset.stat as keyof PluginState;
    element.textContent = String(state[key]);
  });

  const running = state.job.status === 'running';
  byId<HTMLButtonElement>('ntwp-sync-smart').hidden = running;
  byId<HTMLButtonElement>('ntwp-sync-full').hidden = running;
  byId<HTMLButtonElement>('ntwp-sync-cancel').hidden = !running;
  byId('ntwp-progress').hidden = !running;
  byId('ntwp-result').hidden = running || state.job.finished === 0;
  if (running) {
    renderProgress(state.job);
  } else if (state.job.finished > 0) {
    renderResult(state);
  }
}

function renderProgress(job: SyncJob): void {
  const bar = byId<HTMLProgressElement>('ntwp-progress-bar');
  const importing = job.phase === 'import' && job.total > 0;
  if (importing) {
    bar.max = job.total;
    bar.value = job.processed;
  } else {
    bar.removeAttribute('value');
  }
  let text = t('listing');
  if (cancelling) {
    text = t('cancelling');
  } else if (importing) {
    text = t('progress', Math.min(job.processed + 1, job.total), job.total);
  }
  byId('ntwp-progress-text').textContent = text;
  byId('ntwp-progress-detail').textContent =
    job.databases > 1 ? t('database', job.database, job.databases) : '';
}

function renderResult(state: PluginState): void {
  const { stats, status } = state.job;
  let result: string = status;
  if (status === 'completed' && stats.aborted > 0) {
    result = 'aborted';
  } else if (status === 'completed' && stats.failed > 0) {
    result = 'errors';
  }
  const changes = stats.imported + stats.updated + stats.deleted + stats.failed;
  byId('ntwp-result').dataset.result = result;
  byId('ntwp-result-title').textContent = t(`result_${result}`);
  byId('ntwp-result-time').textContent = state.job_finished;
  byId('ntwp-result-text').textContent =
    changes === 0 && result === 'completed'
      ? t('no_changes')
      : t('result', stats.imported, stats.updated, stats.deleted, stats.failed);

  const details = byId<HTMLDetailsElement>('ntwp-result-errors');
  details.hidden = stats.errors.length === 0;
  details.querySelector('ul')?.replaceChildren(
    ...stats.errors.map(error => {
      const item = document.createElement('li');
      const page = document.createElement('strong');
      page.textContent = error.page;
      item.append(page, ` ${error.message}`);
      return item;
    })
  );
}

/** Show progress while a step runs. */
async function watch(): Promise<void> {
  while (driving) {
    await sleep(POLL_MS);
    if (!driving) return;
    try {
      const state = await post<PluginState>('get_stats');
      if (driving && state.job.status === 'running') render(state);
    } catch {
      // The step reports connection problems.
    }
  }
}

/** Continue the job until it is done. WP-Cron does the same when the page is closed. */
export async function drive(): Promise<void> {
  if (driving) return;
  driving = true;
  void watch();
  let backoff = 2000;
  try {
    for (;;) {
      let state: PluginState;
      try {
        state = await post<PluginState>('sync_step', {}, STEP_TIMEOUT_MS);
        backoff = 2000;
      } catch (error) {
        if (error instanceof RequestError && error.status === 403) throw error;
        // The server cut the request off. The job is stored, so go on from there.
        byId('ntwp-progress-text').textContent = t('waiting');
        await sleep(backoff);
        backoff = Math.min(backoff * 2, MAX_BACKOFF_MS);
        continue;
      }
      if (state.job.status !== 'running') {
        driving = false;
        render(state);
        return;
      }
      render(state);
      if (state.busy) await sleep(POLL_MS);
    }
  } catch (error) {
    toast((error as Error).message, 'error');
  } finally {
    driving = false;
    cancelling = false;
  }
}

export function initSync(hasUnsavedChanges: () => boolean): void {
  const start = async (incremental: boolean) => {
    if (driving) return;
    if (hasUnsavedChanges()) {
      toast(t('save_first'), 'error');
      return;
    }
    try {
      render(
        await post<PluginState>('manual_sync', {
          incremental: incremental ? '1' : '0',
        })
      );
      byId('ntwp-sync-cancel').focus();
      await drive();
    } catch (error) {
      toast((error as Error).message, 'error');
    }
  };
  byId('ntwp-sync-smart').addEventListener('click', () => void start(true));
  byId('ntwp-sync-full').addEventListener('click', () => {
    if (window.confirm(t('confirm_full_sync'))) void start(false);
  });
  byId('ntwp-sync-cancel').addEventListener('click', () => {
    cancelling = true;
    byId('ntwp-progress-text').textContent = t('cancelling');
    post<PluginState>('cancel_sync').then(
      state => {
        if (state.job.status !== 'running') render(state);
      },
      (error: Error) => {
        cancelling = false;
        toast(error.message, 'error');
      }
    );
  });

  render(window.notionToWp.state);
  if (window.notionToWp.state.job.status === 'running') void drive();
}
