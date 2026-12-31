import type { PluginState } from '../shared/types/wordpress';
import { post, RequestError, t } from '../shared/utils/ajax';
import { all, busy, byId, confirm, onPress, toast } from './dom';
import { initList } from './lists';
import { render } from './sync';
import { showTab } from './tabs';

let form: HTMLFormElement;
let saved = '';

const snapshot = () =>
  new URLSearchParams(
    new FormData(form) as unknown as Record<string, string>
  ).toString();

export const hasUnsavedChanges = (): boolean => snapshot() !== saved;

function updateSaveStatus(): void {
  const unsaved = hasUnsavedChanges();
  byId('ntwp-app').classList.toggle('has-changes', unsaved);
  byId('ntwp-save-status').textContent = unsaved ? t('unsaved') : '';
  byId<HTMLButtonElement>('ntwp-save').disabled = !unsaved;
}

/** Lead to the input the server complained about. */
function showInvalid(field: string): void {
  const input = document.getElementById(field);
  const panel = input?.closest('.ntwp-panel');
  if (!input || !panel) return;
  showTab(panel.id.replace('ntwp-panel-', ''));
  const details = input.closest('details');
  if (details) details.open = true;
  input.setAttribute('aria-invalid', 'true');
  input.focus();
}

// ==================== Key ====================

const keyInput = () => byId<HTMLInputElement>('notion_api_key');
const clearKey = () => byId<HTMLInputElement>('clear_api_key');

function renderKey(hint: string): void {
  const removing = clearKey().checked;
  let placeholder = 'ntn_…';
  if (removing) placeholder = t('key_removed');
  else if (hint) placeholder = t('key_saved', hint);
  keyInput().placeholder = placeholder;
  byId('ntwp-remove-key').hidden = !hint || removing;
}

function initKey(): void {
  const key = keyInput();
  const toggle = byId('ntwp-toggle-key');
  toggle.addEventListener('click', () => {
    const reveal = key.type === 'password';
    key.type = reveal ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(reveal));
  });
  byId('ntwp-remove-key').addEventListener('click', () => {
    key.value = '';
    clearKey().checked = true;
    renderKey('-');
    updateSaveStatus();
    key.focus();
  });
  key.addEventListener('input', () => {
    clearKey().checked = false;
  });
  renderKey(window.notionToWp.state.key_hint);
}

// ==================== Saving ====================

export async function save(): Promise<void> {
  const language = byId<HTMLSelectElement>('plugin_language');
  const languageChanged =
    !language.selectedOptions[0].defaultSelected &&
    Array.from(language.options).some(option => option.defaultSelected);
  const sent = snapshot();
  try {
    const state = await post<PluginState>('save_settings', new FormData(form));
    // What was entered in the meantime is still to be saved.
    const unchanged = snapshot() === sent;
    if (unchanged) {
      keyInput().value = '';
      clearKey().checked = false;
      saved = snapshot();
    }
    renderKey(state.key_hint);
    render(state);
    toast(t('saved'), 'success');
    // The page is written in the language of the plugin.
    if (languageChanged && unchanged) window.location.reload();
  } catch (error) {
    if (error instanceof RequestError && error.field) showInvalid(error.field);
    throw error;
  }
}

// ==================== Other controls ====================

function initWebhook(): void {
  const token = byId<HTMLInputElement>('verification_token');
  onPress('ntwp-refresh-token', async () => {
    token.value = (await post<{ token: string }>('read_webhook_token')).token;
    if (!token.value) throw new Error(t('token_waiting'));
  });
  onPress('ntwp-reset-token', async () => {
    if (token.value && !(await confirm('reset', true))) return;
    await post('reset_webhook_token');
    token.value = '';
  });

  all<HTMLButtonElement>('[data-copy]').forEach(button =>
    button.addEventListener('click', () => {
      const source = byId<HTMLInputElement>(button.dataset.copy!);
      source.select();
      // The clipboard API is missing on sites without HTTPS.
      const copied = navigator.clipboard
        ? navigator.clipboard.writeText(source.value)
        : // eslint-disable-next-line @typescript-eslint/no-deprecated -- No other way there.
          document.execCommand('copy')
          ? Promise.resolve()
          : Promise.reject(new Error());
      copied.then(
        () => toast(t('copied'), 'success'),
        () => toast(t('copy_failed'), 'error')
      );
    })
  );
}

/** Settings that only matter when another one is on. */
function initDependencies(): void {
  const update = () => {
    const checked = (id: string) => byId<HTMLInputElement>(id).checked;
    byId('ntwp-webhook').hidden = !checked('webhook_enabled');
    byId('ntwp-cdn').hidden = !checked('enable_cdn');
    byId('ntwp-custom-cdn').hidden =
      byId<HTMLSelectElement>('cdn_provider').value !== 'custom';
  };
  form.addEventListener('change', update);
  update();

  const range = byId<HTMLInputElement>('concurrent_requests');
  const showRange = () => {
    range.nextElementSibling!.textContent = range.value;
    const share = (Number(range.value) - 1) / 9;
    range.style.setProperty('--value', `${share * 100}%`);
  };
  range.addEventListener('input', showRange);
  showRange();
}

function initTools(): void {
  const log = byId('ntwp-log');
  onPress('ntwp-view-log', async () => {
    const file = byId<HTMLSelectElement>('ntwp-log-file').value;
    const { content } = await post<{ content: string }>('view_log', { file });
    log.textContent = content || t('log_empty');
    log.hidden = false;
    log.scrollTop = log.scrollHeight;
  });
  onPress('ntwp-clear-logs', async () => {
    if (!(await confirm('clear', true))) return;
    toast((await post<{ message: string }>('clear_logs')).message, 'success');
    byId('ntwp-logs').hidden = true;
  });

  const changeIndex = async (action: string) => {
    const result = await post<{ message: string }>(action, {}, 180000);
    toast(result.message, 'success');
    byId('ntwp-create-index').hidden = action === 'create_index';
    byId('ntwp-remove-index').hidden = action !== 'create_index';
  };
  onPress('ntwp-create-index', () => changeIndex('create_index'));
  onPress('ntwp-remove-index', () => changeIndex('remove_index'));
}

// ==================== Setup ====================

/** @returns Adds a row for a database, see initList(). */
export function initSettings(): () => HTMLElement {
  form = byId<HTMLFormElement>('ntwp-settings');
  initKey();
  initWebhook();
  initDependencies();
  initTools();
  initList('custom-fields', updateSaveStatus);
  initList('embedded-views', updateSaveStatus);
  const addDatabase = initList('databases', updateSaveStatus);
  byId('ntwp-reset-mapping').addEventListener('click', () => {
    all<HTMLInputElement>('[data-mapping]').forEach(input => {
      input.value = input.dataset.mapping!;
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
  });
  saved = snapshot();

  form.addEventListener('input', event => {
    (event.target as Element).removeAttribute('aria-invalid');
    updateSaveStatus();
  });
  form.addEventListener('change', updateSaveStatus);
  form.addEventListener('submit', event => {
    event.preventDefault();
    void busy(byId<HTMLButtonElement>('ntwp-save'), save).then(
      updateSaveStatus
    );
  });
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
      event.preventDefault();
      if (hasUnsavedChanges()) form.requestSubmit(byId('ntwp-save'));
    }
  });
  window.addEventListener('beforeunload', event => {
    if (hasUnsavedChanges()) event.preventDefault();
  });
  return addDatabase;
}
