import type { PluginState } from '../shared/types/wordpress';
import { post, RequestError, t } from '../shared/utils/ajax';
import { all, busy, byId, confirm, onPress, toast } from './dom';
import { initList } from './lists';
import { render } from './sync';
import { showTab } from './tabs';
import { initWebhook } from './webhook';

let form: HTMLFormElement;
let saved = '';

function snapshot(): string {
  const data = new FormData(form);
  // Saved at once, see initWebhook().
  data.delete('webhook_enabled');
  return new URLSearchParams(
    data as unknown as Record<string, string>
  ).toString();
}

export const hasUnsavedChanges = (): boolean => snapshot() !== saved;

function updateSaveStatus(): void {
  const unsaved = hasUnsavedChanges();
  byId('foldship-app').classList.toggle('has-changes', unsaved);
  byId('foldship-save-status').textContent = unsaved ? t('unsaved') : '';
  byId<HTMLButtonElement>('foldship-save').disabled = !unsaved;
}

/** Lead to the input the server complained about. */
function showInvalid(field: string): void {
  const input = document.getElementById(field);
  const panel = input?.closest('.foldship-panel');
  if (!input || !panel) return;
  showTab(panel.id.replace('foldship-panel-', ''));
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
  byId('foldship-remove-key').hidden =
    !hint || removing || window.foldship.state.key_fixed;
}

function initKey(): void {
  const key = keyInput();
  const toggle = byId('foldship-toggle-key');
  toggle.addEventListener('click', () => {
    const reveal = key.type === 'password';
    key.type = reveal ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(reveal));
  });
  byId('foldship-remove-key').addEventListener('click', () => {
    key.value = '';
    clearKey().checked = true;
    renderKey('-');
    updateSaveStatus();
    key.focus();
  });
  key.addEventListener('input', () => {
    clearKey().checked = false;
  });
  renderKey(window.foldship.state.key_hint);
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
    window.foldship.state = state;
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

/** Copy the text of an input, or what stands for it. */
function copy(input: HTMLInputElement, text = input.value): void {
  const original = input.value;
  input.value = text;
  input.select();
  // The clipboard API is missing on sites without HTTPS.
  const copied = navigator.clipboard
    ? navigator.clipboard.writeText(text)
    : // eslint-disable-next-line @typescript-eslint/no-deprecated -- No other way there.
      document.execCommand('copy')
      ? Promise.resolve()
      : Promise.reject(new Error());
  input.value = original;
  copied.then(
    () => toast(t('copied'), 'success'),
    () => toast(t('copy_failed'), 'error')
  );
}

function initCopyButtons(): void {
  form.addEventListener('click', event => {
    const button = (event.target as Element).closest<HTMLButtonElement>(
      '[data-copy], [data-shortcode]'
    );
    if (!button) return;
    const { copy: id, shortcode } = button.dataset;
    if (id) {
      copy(byId<HTMLInputElement>(id));
      return;
    }
    const input = button.parentElement!.querySelector('input')!;
    const link = input.value.trim();
    if (link) copy(input, `[${shortcode} link="${link}"]`);
    else input.focus();
  });
}

/** Settings that only matter when another one is on. */
function initDependencies(): void {
  const update = () => {
    const checked = (id: string) => byId<HTMLInputElement>(id).checked;
    byId('foldship-webhook').hidden = !checked('webhook_enabled');
    // The edition for WordPress.org has no CDN.
    if (document.getElementById('foldship-cdn')) {
      byId('foldship-cdn').hidden = !checked('enable_cdn');
      byId('foldship-custom-cdn').hidden =
        byId<HTMLSelectElement>('cdn_provider').value !== 'custom';
    }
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
  const log = byId('foldship-log');
  onPress('foldship-view-log', async () => {
    const file = byId<HTMLSelectElement>('foldship-log-file').value;
    const { content } = await post<{ content: string }>('view_log', { file });
    log.textContent = content || t('log_empty');
    log.hidden = false;
    log.scrollTop = log.scrollHeight;
  });
  onPress('foldship-clear-logs', async () => {
    if (!(await confirm('clear', true))) return;
    toast((await post<{ message: string }>('clear_logs')).message, 'success');
    byId('foldship-logs').hidden = true;
  });

  const changeIndex = async (action: string) => {
    const result = await post<{ message: string }>(action, {}, 180000);
    toast(result.message, 'success');
    byId('foldship-create-index').hidden = action === 'create_index';
    byId('foldship-remove-index').hidden = action !== 'create_index';
  };
  onPress('foldship-create-index', () => changeIndex('create_index'));
  onPress('foldship-remove-index', () => changeIndex('remove_index'));
}

// ==================== Setup ====================

/** @returns Adds a row for a database, see initList(). */
export function initSettings(): () => HTMLElement {
  form = byId<HTMLFormElement>('foldship-settings');
  initKey();
  initCopyButtons();
  initWebhook();
  initDependencies();
  initTools();
  initList('custom-fields', updateSaveStatus);
  initList('embedded-views', updateSaveStatus);
  initList('placed-databases', updateSaveStatus);
  const addDatabase = initList('databases', updateSaveStatus);
  byId('foldship-reset-mapping').addEventListener('click', () => {
    all<HTMLInputElement>('[data-default]').forEach(input => {
      input.value = input.dataset.default!;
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
    void busy(byId<HTMLButtonElement>('foldship-save'), save).then(
      updateSaveStatus
    );
  });
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
      event.preventDefault();
      if (hasUnsavedChanges()) form.requestSubmit(byId('foldship-save'));
    }
  });
  window.addEventListener('beforeunload', event => {
    if (hasUnsavedChanges()) event.preventDefault();
  });
  return addDatabase;
}
