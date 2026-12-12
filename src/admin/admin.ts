import '../styles/admin/admin.scss';
import { initSettingsAndSync } from './syncAndSettings';
import { initPanels, refreshStats } from './panels';

const TAB_STORAGE_KEY = 'ntwp_active_admin_tab';

function activateTab(tabId: string, focusPanel: boolean): void {
  const targetPanel = document.getElementById(tabId);
  const targetButton = document.querySelector<HTMLButtonElement>(
    `.notion-wp-menu-item[data-tab="${CSS.escape(tabId)}"]`
  );
  if (!targetPanel || !targetButton) return;

  document
    .querySelectorAll<HTMLButtonElement>('.notion-wp-menu-item')
    .forEach(button => {
      const active = button === targetButton;
      button.classList.toggle('active', active);
      button.setAttribute('aria-selected', String(active));
      button.tabIndex = active ? 0 : -1;
    });

  document
    .querySelectorAll<HTMLElement>('.notion-wp-tab-content')
    .forEach(panel => {
      const active = panel === targetPanel;
      panel.classList.toggle('active', active);
      panel.hidden = !active;
    });

  window.sessionStorage.setItem(TAB_STORAGE_KEY, tabId);
  window.history.replaceState(null, '', `#${tabId}`);
  if (focusPanel) {
    targetPanel.setAttribute('tabindex', '-1');
    targetPanel.focus({ preventScroll: true });
  }
}

function initTabs(): void {
  const buttons = Array.from(
    document.querySelectorAll<HTMLButtonElement>('.notion-wp-menu-item')
  );
  buttons.forEach((button, index) => {
    button.addEventListener('click', () => {
      const tabId = button.dataset.tab;
      if (tabId) activateTab(tabId, true);
    });

    button.addEventListener('keydown', event => {
      let targetIndex: number | null = null;
      if (event.key === 'ArrowDown' || event.key === 'ArrowRight') {
        targetIndex = (index + 1) % buttons.length;
      } else if (event.key === 'ArrowUp' || event.key === 'ArrowLeft') {
        targetIndex = (index - 1 + buttons.length) % buttons.length;
      } else if (event.key === 'Home') {
        targetIndex = 0;
      } else if (event.key === 'End') {
        targetIndex = buttons.length - 1;
      }
      if (targetIndex === null) return;
      event.preventDefault();
      const target = buttons[targetIndex];
      const tabId = target.dataset.tab;
      if (tabId) activateTab(tabId, false);
      target.focus();
    });
  });

  const savedTab = window.sessionStorage.getItem(TAB_STORAGE_KEY);
  if (savedTab && document.getElementById(savedTab)) {
    activateTab(savedTab, false);
  }
}

let initialized = false;

function initAdmin(): void {
  if (initialized) return;
  initTabs();
  initSettingsAndSync(activateTab, () => {
    void refreshStats();
  });
  initPanels();
  initialized = true;

  if (window.notionToWp) {
    window.notionToWp.adminInteractions = {
      isInitialized: () => initialized,
    };
  }
}

window.NotionWpAdmin = { init: initAdmin };

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initAdmin);
} else {
  initAdmin();
}
