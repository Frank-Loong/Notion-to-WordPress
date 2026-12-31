const STORAGE_KEY = 'ntwp_admin_tab';

/** Show a tab. Its fields stay in the form, so saving always covers all tabs. */
export function showTab(name: string, focusPanel = false): void {
  const tabs = Array.from(
    document.querySelectorAll<HTMLButtonElement>('.ntwp-tab')
  );
  if (!tabs.some(tab => tab.dataset.tab === name)) return;
  tabs.forEach(tab => {
    const active = tab.dataset.tab === name;
    const panel = document.getElementById(`ntwp-panel-${tab.dataset.tab}`);
    tab.setAttribute('aria-selected', String(active));
    tab.tabIndex = active ? 0 : -1;
    panel?.classList.toggle('is-active', active);
    if (active) tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    if (active && focusPanel) panel?.focus({ preventScroll: true });
  });
  const app = document.getElementById('ntwp-app');
  app?.setAttribute('data-tab', name);
  if (app && app.getBoundingClientRect().top < 0) app.scrollIntoView();
  try {
    window.sessionStorage.setItem(STORAGE_KEY, name);
  } catch {
    // Storage may be blocked; the tab is simply not remembered.
  }
}

export function initTabs(): void {
  const tabs = Array.from(
    document.querySelectorAll<HTMLButtonElement>('.ntwp-tab')
  );
  const steps: Record<string, number> = {
    ArrowDown: 1,
    ArrowRight: 1,
    ArrowUp: -1,
    ArrowLeft: -1,
  };
  tabs.forEach((tab, index) => {
    tab.addEventListener('click', () => showTab(tab.dataset.tab ?? ''));
    tab.addEventListener('keydown', event => {
      let next = index;
      if (event.key in steps) {
        next = (index + steps[event.key] + tabs.length) % tabs.length;
      } else if (event.key === 'Home') {
        next = 0;
      } else if (event.key === 'End') {
        next = tabs.length - 1;
      } else {
        return;
      }
      event.preventDefault();
      showTab(tabs[next].dataset.tab ?? '');
      tabs[next].focus();
    });
  });
  document
    .querySelectorAll<HTMLElement>('[data-goto]')
    .forEach(link =>
      link.addEventListener('click', () =>
        showTab(link.dataset.goto ?? '', true)
      )
    );

  let saved: string | null = null;
  try {
    saved = window.sessionStorage.getItem(STORAGE_KEY);
  } catch {
    // See above.
  }
  showTab(saved ?? 'overview');
}
