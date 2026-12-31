import type { PluginState } from '../shared/types/wordpress';
import { post, RequestError, t } from '../shared/utils/ajax';
import { busy, byId, toast } from './dom';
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

async function save(): Promise<void> {
  const language = byId<HTMLSelectElement>('plugin_language');
  const languageChanged =
    !language.querySelector<HTMLOptionElement>('option:checked')
      ?.defaultSelected;
  const key = byId<HTMLInputElement>('notion_to_wordpress_api_key');
  const clearKey = document.getElementById(
    'clear_api_key'
  ) as HTMLInputElement | null;
  const keyChanged = key.value !== '' || Boolean(clearKey?.checked);
  const sent = snapshot();
  try {
    const result = await post<{ message: string; state: PluginState }>(
      'save_settings',
      new FormData(form)
    );
    saved = sent;
    updateSaveStatus();
    toast(result.message, 'success');
    render(result.state);
    if (languageChanged || keyChanged) {
      // The page shows the new language, and which key is stored.
      window.location.reload();
    }
  } catch (error) {
    if (error instanceof RequestError && error.field) showInvalid(error.field);
    throw error;
  }
}

function initConnection(): void {
  const key = byId<HTMLInputElement>('notion_to_wordpress_api_key');
  const toggle = byId('ntwp-toggle-key');
  toggle.addEventListener('click', () => {
    const reveal = key.type === 'password';
    key.type = reveal ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(reveal));
  });

  const test = byId<HTMLButtonElement>('ntwp-test');
  test.addEventListener(
    'click',
    () =>
      void busy(test, async () => {
        try {
          const result = await post<{ message: string }>('test_connection', {
            api_key: key.value.trim(),
            database_id: byId<HTMLInputElement>(
              'notion_to_wordpress_database_id'
            ).value.trim(),
          });
          toast(result.message, 'success');
        } catch (error) {
          if (error instanceof RequestError && error.field) {
            showInvalid(error.field);
          }
          throw error;
        }
      })
  );

  const token = byId<HTMLInputElement>('verification_token');
  const refresh = byId<HTMLButtonElement>('ntwp-refresh-token');
  refresh.addEventListener(
    'click',
    () =>
      void busy(refresh, async () => {
        const result = await post<{ verification_token: string }>(
          'refresh_verification_token'
        );
        token.value = result.verification_token;
        if (!token.value) toast(t('token_waiting'), 'error');
      })
  );

  const reset = byId<HTMLButtonElement>('ntwp-reset-token');
  reset.addEventListener('click', () => {
    if (token.value && !window.confirm(t('confirm_reset'))) return;
    void busy(reset, async () => {
      await post('reset_verification_token');
      token.value = '';
    });
  });

  document
    .querySelectorAll<HTMLButtonElement>('[data-copy]')
    .forEach(button => {
      button.addEventListener('click', () => {
        const source = byId<HTMLInputElement>(button.dataset.copy ?? '');
        source.select();
        // The clipboard API is missing on sites without HTTPS.
        const copied = navigator.clipboard
          ? navigator.clipboard.writeText(source.value)
          : document.execCommand('copy')
            ? Promise.resolve()
            : Promise.reject(new Error());
        copied.then(
          () => toast(t('copied'), 'success'),
          () => toast(t('copy_failed'), 'error')
        );
      });
    });
}

function initToggles(): void {
  const provider = byId<HTMLSelectElement>('cdn_provider');
  const update = () => {
    byId('ntwp-webhook').hidden =
      !byId<HTMLInputElement>('webhook_enabled').checked;
    byId('ntwp-cdn').hidden = !byId<HTMLInputElement>('enable_cdn').checked;
    byId('ntwp-custom-cdn').hidden = provider.value !== 'custom';
  };
  form.addEventListener('change', update);
  update();
}

function initMapping(): void {
  const template = byId<HTMLSelectElement>('field_template');
  const inputs = Array.from(
    document.querySelectorAll<HTMLInputElement>('[data-mapping]')
  );
  template.addEventListener('change', () => {
    const names = window.notionToWp.templates[template.value];
    if (names) {
      inputs.forEach(input => (input.value = names[input.dataset.mapping!]));
    } else {
      inputs[0]?.focus();
    }
  });
  inputs.forEach(input =>
    input.addEventListener('input', () => (template.value = 'custom'))
  );

  const list = byId('ntwp-custom-fields');
  const row = byId<HTMLTemplateElement>('ntwp-custom-field-template');
  let next = list.children.length;
  byId('ntwp-add-field').addEventListener('click', () => {
    const html = row.innerHTML.replace(/__index__/g, String(next++));
    list.insertAdjacentHTML('beforeend', html);
    list.lastElementChild?.querySelector('input')?.focus();
  });
  list.addEventListener('click', event => {
    const button = (event.target as Element).closest('.ntwp-remove-field');
    if (!button) return;
    button.closest('.ntwp-custom-field')?.remove();
    byId('ntwp-add-field').focus();
    updateSaveStatus();
  });
}

function initTools(): void {
  const log = byId('ntwp-log');
  const view = byId<HTMLButtonElement>('ntwp-view-log');
  view.addEventListener(
    'click',
    () =>
      void busy(view, async () => {
        const file = byId<HTMLSelectElement>('ntwp-log-file').value;
        const { content } = await post<{ content: string }>('view_log', {
          file,
        });
        log.textContent = content || t('log_empty');
        log.hidden = false;
        log.scrollTop = log.scrollHeight;
      })
  );
  const clear = byId<HTMLButtonElement>('ntwp-clear-logs');
  clear.addEventListener('click', () => {
    if (!window.confirm(t('confirm_clear'))) return;
    void busy(clear, async () => {
      toast((await post<{ message: string }>('clear_logs')).message, 'success');
      byId('ntwp-logs').hidden = true;
    });
  });

  const create = byId<HTMLButtonElement>('ntwp-create-index');
  const remove = byId<HTMLButtonElement>('ntwp-remove-index');
  const change = (action: string, button: HTMLButtonElement) =>
    void busy(button, async () => {
      toast(
        (await post<{ message: string }>(action, {}, 180000)).message,
        'success'
      );
      create.hidden = action === 'create_index';
      remove.hidden = action !== 'create_index';
    });
  create.addEventListener('click', () => change('create_index', create));
  remove.addEventListener('click', () => change('remove_index', remove));
}

export function initSettings(): void {
  form = byId<HTMLFormElement>('ntwp-settings');
  initConnection();
  initToggles();
  initMapping();
  initTools();
  saved = snapshot();

  form.addEventListener('input', event => {
    (event.target as Element).removeAttribute('aria-invalid');
    updateSaveStatus();
  });
  form.addEventListener('change', updateSaveStatus);
  form.addEventListener('submit', event => {
    event.preventDefault();
    void busy(byId<HTMLButtonElement>('ntwp-save'), save);
  });
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
      event.preventDefault();
      form.requestSubmit(byId<HTMLButtonElement>('ntwp-save'));
    }
  });
  window.addEventListener('beforeunload', event => {
    if (hasUnsavedChanges()) event.preventDefault();
  });
}
