import { t } from '../shared/utils/ajax';

/** An element that the settings page always contains. */
export function byId<T extends HTMLElement = HTMLElement>(id: string): T {
  const element = document.getElementById(id);
  if (!element) {
    throw new Error(`Missing element #${id}`);
  }
  return element as T;
}

export const all = <T extends HTMLElement>(selector: string): T[] =>
  Array.from(document.querySelectorAll<T>(selector));

const SVG = 'http://www.w3.org/2000/svg';

/** One of the icons the page contains, see NTWP\Admin\Form. */
export function icon(name: string): SVGSVGElement {
  const svg = document.createElementNS(SVG, 'svg');
  const use = document.createElementNS(SVG, 'use');
  svg.classList.add('ntwp-icon');
  svg.setAttribute('aria-hidden', 'true');
  use.setAttribute('href', `#ntwp-icon-${name}`);
  svg.append(use);
  return svg;
}

let toastTimer = 0;

/** Short message that screen readers announce, too. */
export function toast(message: string, type: 'success' | 'error'): void {
  let element = document.getElementById('ntwp-toast');
  if (!element) {
    element = document.createElement('div');
    element.id = 'ntwp-toast';
    element.setAttribute('role', 'status');
    byId('ntwp-app').append(element);
    // Lets the first message slide in, and be announced.
    element.getBoundingClientRect();
  }
  const text = document.createElement('span');
  text.textContent = message;
  element.className = `ntwp-toast is-${type} is-visible`;
  element.replaceChildren(icon(type === 'error' ? 'alert' : 'check'), text);
  window.clearTimeout(toastTimer);
  toastTimer = window.setTimeout(
    () => element.classList.remove('is-visible'),
    type === 'error' ? 8000 : 3000
  );
}

/** Ask before something that cannot be undone. Uses the texts <name>_title, _text and _yes. */
export function confirm(name: string, danger = false): Promise<boolean> {
  const dialog = byId<HTMLDialogElement>('ntwp-dialog');
  const yes = byId('ntwp-dialog-yes');
  byId('ntwp-dialog-title').textContent = t(`${name}_title`);
  byId('ntwp-dialog-text').textContent = t(`${name}_text`);
  yes.firstElementChild!.textContent = t(`${name}_yes`);
  yes.classList.toggle('is-destructive', danger);
  dialog.returnValue = '';
  dialog.showModal();
  return new Promise(resolve =>
    dialog.addEventListener(
      'close',
      () => resolve(dialog.returnValue === 'yes'),
      { once: true }
    )
  );
}

/** Disable a button while something runs, and show errors. */
export async function busy(
  button: HTMLButtonElement,
  task: () => Promise<void>
): Promise<void> {
  if (button.disabled) return;
  button.disabled = true;
  button.classList.add('is-busy');
  try {
    await task();
  } catch (error) {
    toast((error as Error).message, 'error');
  } finally {
    button.disabled = false;
    button.classList.remove('is-busy');
  }
}

/** Run a task when a button is pressed, see busy(). */
export function onPress(
  id: string,
  task: (button: HTMLButtonElement) => Promise<void>
): void {
  const button = byId<HTMLButtonElement>(id);
  button.addEventListener('click', () => void busy(button, () => task(button)));
}
