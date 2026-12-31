import { all, byId } from './dom';

const STORAGE_KEY = 'foldship_admin_tab';

const tabs = () => all<HTMLButtonElement>('.foldship-tab');

/** Show a pane. Its fields stay in the form, so saving always covers all panes. */
export function showTab(name: string): void {
  const active = tabs().find(tab => tab.dataset.tab === name);
  if (!active) return;
  tabs().forEach(tab => {
    tab.setAttribute('aria-selected', String(tab === active));
    tab.tabIndex = tab === active ? 0 : -1;
    byId(`foldship-panel-${tab.dataset.tab}`).classList.toggle(
      'is-active',
      tab === active
    );
  });
  active.scrollIntoView({ block: 'nearest', inline: 'center' });
  byId('foldship-title').textContent = active.textContent.trim();
  const app = byId('foldship-app');
  app.dataset.tab = name;
  app.dispatchEvent(new CustomEvent('foldship:tab', { detail: name }));
  window.scrollTo(0, 0);
  try {
    window.sessionStorage.setItem(STORAGE_KEY, name);
  } catch {
    // Storage may be blocked; the pane is simply not remembered.
  }
}

export function initTabs(): void {
  const steps: Record<string, number> = {
    ArrowDown: 1,
    ArrowRight: 1,
    ArrowUp: -1,
    ArrowLeft: -1,
  };
  tabs().forEach((tab, index, list) => {
    tab.addEventListener('click', () => showTab(tab.dataset.tab!));
    tab.addEventListener('keydown', event => {
      let next: number;
      if (event.key in steps) {
        next = (index + steps[event.key] + list.length) % list.length;
      } else if (event.key === 'Home') {
        next = 0;
      } else if (event.key === 'End') {
        next = list.length - 1;
      } else {
        return;
      }
      event.preventDefault();
      showTab(list[next].dataset.tab!);
      list[next].focus();
    });
  });

  // The title moves into the toolbar when the large one has been scrolled away.
  const toolbar = document.querySelector('.foldship-toolbar');
  const update = () =>
    toolbar?.classList.toggle('is-scrolled', window.scrollY > 40);
  window.addEventListener('scroll', update, { passive: true });
  update();

  let saved: string | null = null;
  try {
    saved = window.sessionStorage.getItem(STORAGE_KEY);
  } catch {
    // See above.
  }
  showTab(saved ?? 'overview');
}
