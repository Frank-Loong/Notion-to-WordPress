import type { WebhookState } from '../shared/types/wordpress';
import { post, t } from '../shared/utils/ajax';
import { byId, confirm, onPress, toast } from './dom';
import { relativeTime } from './sync';

const POLL_MS = 3000;

let state = window.notionToWp.webhook;
let obstacle = '';
let timer = 0;

const toggle = () => byId<HTMLInputElement>('webhook_enabled');

function describe(): string {
  if (state.refused > state.event) {
    return t('webhook_refused', relativeTime(state.refused), state.reason);
  }
  if (state.event > 0) {
    return t('webhook_connected', relativeTime(state.event));
  }
  if (state.token) return t('webhook_token');
  return obstacle ? t('webhook_obstacle', obstacle) : t('webhook_waiting');
}

function render(): void {
  const status = byId('foldship-webhook-status');
  const failed = state.refused > state.event || (!state.token && obstacle);
  status.textContent = describe();
  status.classList.toggle('is-warning', Boolean(failed));
  status.classList.toggle('is-success', !failed && state.event > 0);
  byId<HTMLInputElement>('verification_token').value = state.token;
  byId('foldship-reset-token').hidden = !state.token;
}

/** Ask for news while someone is looking, until the first event has arrived. */
function watch(): void {
  window.clearTimeout(timer);
  if (!toggle().checked || (state.event > 0 && state.refused <= state.event)) {
    return;
  }
  timer = window.setTimeout(async () => {
    if (!document.hidden && byId('webhook_url').offsetParent) {
      const { token } = state;
      try {
        state = await post<WebhookState>('get_webhook');
        render();
        if (state.token && state.token !== token) {
          toast(t('webhook_token'), 'success');
        }
      } catch {
        // Try again.
      }
    }
    watch();
  }, POLL_MS);
}

/** The switch takes effect at once, because Notion contacts the site while the settings are open. */
async function saveSwitch(): Promise<void> {
  const input = toggle();
  input.disabled = true;
  try {
    const { obstacle: found, ...rest } = await post<
      WebhookState & { obstacle: string }
    >('enable_webhook', { enabled: input.checked ? '1' : '0' });
    state = rest;
    obstacle = found;
    render();
  } catch (error) {
    input.checked = !input.checked;
    byId('foldship-webhook').hidden = !input.checked;
    toast((error as Error).message, 'error');
  } finally {
    input.disabled = false;
    watch();
  }
}

export function initWebhook(): void {
  toggle().addEventListener('change', () => void saveSwitch());
  onPress('foldship-reset-token', async () => {
    if (!(await confirm('reset', true))) return;
    state = await post<WebhookState>('reset_webhook_token');
    render();
    watch();
  });
  render();
  watch();
}
