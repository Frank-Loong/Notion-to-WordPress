/** Tabs, calendars, and links that lead into folded content. */

let count = 0;

/** Turn sections below each other into tabs. */
export function initTabs(root: HTMLElement): void {
  const panels = Array.from(root.children) as HTMLElement[];
  const list = document.createElement('div');
  list.className = 'notion-tab-list';
  list.setAttribute('role', 'tablist');
  const tabs = panels.map(panel => {
    const title = panel.firstElementChild as HTMLElement;
    const tab = document.createElement('button');
    tab.type = 'button';
    tab.id = `notion-tab-${++count}`;
    tab.append(...Array.from(title.childNodes));
    tab.setAttribute('role', 'tab');
    title.remove();
    panel.id ||= `notion-panel-${count}`;
    tab.setAttribute('aria-controls', panel.id);
    panel.setAttribute('role', 'tabpanel');
    panel.setAttribute('aria-labelledby', tab.id);
    list.append(tab);
    return tab;
  });
  const select = (index: number) =>
    tabs.forEach((tab, number) => {
      const isSelected = number === index;
      tab.setAttribute('aria-selected', String(isSelected));
      tab.tabIndex = isSelected ? 0 : -1;
      panels[number].hidden = !isSelected;
    });
  tabs.forEach((tab, index) => {
    tab.addEventListener('click', () => select(index));
    tab.addEventListener('keydown', event => {
      const target = {
        ArrowRight: (index + 1) % tabs.length,
        ArrowLeft: (index + tabs.length - 1) % tabs.length,
        Home: 0,
        End: tabs.length - 1,
      }[event.key];
      if (target === undefined) return;
      event.preventDefault();
      select(target);
      tabs[target].focus();
    });
  });
  root.prepend(list);
  select(0);
  root.classList.add('is-ready');
}

/** Show one month at a time: this one, or the closest that has entries. */
export function initCalendar(root: HTMLElement): void {
  const months = Array.from(root.children) as HTMLElement[];
  const now = new Date();
  const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
  const next = months.findIndex(month => month.dataset.month! >= today);
  let current = next < 0 ? months.length - 1 : next;

  const button = (label: string, text: string, step: number) => {
    const element = document.createElement('button');
    element.type = 'button';
    element.textContent = text;
    element.setAttribute('aria-label', label);
    element.addEventListener('click', () => {
      current += step;
      show();
    });
    return element;
  };
  const previous = button(window.foldshipContent.previous, '‹', -1);
  const following = button(window.foldshipContent.next, '›', 1);
  const show = () => {
    months.forEach((month, index) => (month.hidden = index !== current));
    previous.disabled = current === 0;
    following.disabled = current === months.length - 1;
  };
  const buttons = document.createElement('div');
  buttons.className = 'notion-calendar-buttons';
  buttons.append(previous, following);
  if (months.length > 1) root.prepend(buttons);
  show();
  root.classList.add('is-ready');
}

/** Open whatever hides the target of the address, then go there. */
export function reveal(): void {
  const id = decodeURIComponent(window.location.hash.slice(1));
  const target = id ? document.getElementById(id) : null;
  if (!target?.closest('.notion-block, .notion-panel')) return;
  let isHidden = false;
  for (
    let element: HTMLElement | null = target;
    element;
    element = element.parentElement
  ) {
    if (element instanceof HTMLDetailsElement && !element.open) {
      element.open = true;
      isHidden = true;
    }
    if (element.hidden && element.classList.contains('notion-panel')) {
      document
        .getElementById(element.getAttribute('aria-labelledby')!)
        ?.click();
      isHidden = true;
    }
  }
  if (isHidden) target.scrollIntoView();
}

export function start(): void {
  document.querySelectorAll<HTMLElement>('.notion-tabs').forEach(initTabs);
  document
    .querySelectorAll<HTMLElement>('.notion-calendar')
    .forEach(initCalendar);
  reveal();
  window.addEventListener('hashchange', reveal);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', start);
} else {
  start();
}
