export type ToastType = 'success' | 'error' | 'warning' | 'info';

const ICONS: Record<ToastType, string> = {
  success: '✓',
  error: '✕',
  warning: '⚠',
  info: 'ℹ',
};

let container: HTMLElement | null = null;
const timers = new Map<HTMLElement, ReturnType<typeof setTimeout>>();

function ensureContainer(): HTMLElement {
  if (container && document.body.contains(container)) {
    return container;
  }
  container = document.createElement('div');
  container.className = 'toast-container';
  document.body.appendChild(container);
  return container;
}

function dismissToast(el: HTMLElement): void {
  const timer = timers.get(el);
  if (timer) {
    clearTimeout(timer);
    timers.delete(el);
  }
  el.classList.add('toast-exit');
  setTimeout(() => el.remove(), 300);
}

export function showToast(
  message: string,
  type: ToastType = 'info',
  duration = type === 'error' ? 6000 : 4000
): void {
  const host = ensureContainer();
  while (host.children.length >= 5 && host.firstElementChild) {
    dismissToast(host.firstElementChild as HTMLElement);
  }

  const toast = document.createElement('div');
  toast.className = `toast toast-${type}`;

  const content = document.createElement('div');
  content.className = 'toast-content';

  const icon = document.createElement('div');
  icon.className = 'toast-icon';
  icon.textContent = ICONS[type];

  const text = document.createElement('div');
  text.className = 'toast-message';
  text.textContent = message;

  const close = document.createElement('button');
  close.className = 'toast-close';
  close.type = 'button';
  close.setAttribute('aria-label', '关闭通知');
  close.textContent = '×';
  close.addEventListener('click', () => dismissToast(toast));

  content.append(icon, text, close);
  toast.appendChild(content);
  host.appendChild(toast);

  requestAnimationFrame(() => toast.classList.add('toast-enter'));

  if (duration > 0) {
    timers.set(
      toast,
      setTimeout(() => dismissToast(toast), duration)
    );
  }
}

export const showSuccess = (message: string) => showToast(message, 'success');
export const showError = (message: string) => showToast(message, 'error');
export const showWarning = (message: string) => showToast(message, 'warning');
export const showInfo = (message: string) => showToast(message, 'info');
