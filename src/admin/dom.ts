/** An element that the settings template always contains. */
export function byId<T extends HTMLElement = HTMLElement>(id: string): T {
  const element = document.getElementById(id);
  if (!element) {
    throw new Error(`Missing element #${id}`);
  }
  return element as T;
}

let toastTimer = 0;

/** Short message that screen readers announce, too. */
export function toast(message: string, type: 'success' | 'error'): void {
  let element = document.getElementById('ntwp-toast');
  if (!element) {
    element = document.createElement('div');
    element.id = 'ntwp-toast';
    element.setAttribute('role', 'status');
    document.body.append(element);
  }
  element.className = `ntwp-toast is-${type} is-visible`;
  element.textContent = message;
  window.clearTimeout(toastTimer);
  toastTimer = window.setTimeout(
    () => element?.classList.remove('is-visible'),
    type === 'error' ? 8000 : 4000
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
