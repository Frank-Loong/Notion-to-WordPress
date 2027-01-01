/** Tabs, calendars, and links to blocks. */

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

/** The theme may have given a heading another ID. Its class still tells which one it was. */
function find(id: string): HTMLElement | null {
  const target = document.getElementById(id);
  if (target || !id.startsWith('notion-block-')) return target;
  const block = document.getElementsByClassName(id)[0];
  if (!block) return null;
  const anchor = document.createElement('span');
  anchor.id = id;
  anchor.className = 'notion-anchor';
  block.prepend(anchor);
  return anchor;
}

/** Make the target of a link visible. Returns it if the browser could not go there by itself. */
function uncover(hash: string): HTMLElement | null {
  const id = decodeURIComponent(hash.slice(1));
  const wasFound = document.getElementById(id) !== null;
  const target = id ? find(id) : null;
  if (!target?.closest('.notion-block, .notion-panel')) return null;
  let isHidden = !wasFound;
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
  return isHidden ? target : null;
}

/** Go to the block that the address names. */
export function reveal(): void {
  uncover(window.location.hash)?.scrollIntoView();
}

/** Prepare the target before the browser or the theme scrolls to it. */
export function prepare(event: Event): void {
  const link = (event.target as Element).closest<HTMLAnchorElement>(
    'a[href*="#"]'
  );
  if (link?.href.split('#')[0] === window.location.href.split('#')[0]) {
    uncover(link.hash);
  }
}

/** Parse a number with optional currency symbols, commas, or percent sign. */
function parseNumber(text: string): number | null {
  const cleaned = text.replace(/[\s,$€£¥₽₹₩₺₪₱₫₦₿%]/g, '');
  if (!/^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(cleaned)) return null;
  const value = Number(cleaned);
  return Number.isFinite(value) ? value : null;
}

/** What a cell is sorted by: its value where the server provides one, for example for dates, otherwise its text. */
const sortText = (cell?: HTMLTableCellElement) =>
  cell?.dataset.sort ?? (cell?.textContent ?? '').trim();

/** Make inline Notion database tables sortable by clicking any column header. */
export function initSortableTable(table: HTMLTableElement): void {
  const tbody = table.tBodies[0];
  const headers = Array.from(
    table.querySelectorAll<HTMLTableCellElement>('thead > tr > th')
  );
  if (!tbody || tbody.rows.length < 2 || !headers.length) return;

  const sortBy = (index: number, direction: 'ascending' | 'descending') => {
    const rows = Array.from(tbody.rows);
    const factor = direction === 'ascending' ? 1 : -1;
    rows.sort((rowA, rowB) => {
      const a = sortText(rowA.cells[index]);
      const b = sortText(rowB.cells[index]);
      if (!a && !b) return 0;
      if (!a) return 1;
      if (!b) return -1;
      const numA = parseNumber(a);
      const numB = parseNumber(b);
      if (numA !== null && numB !== null) return (numA - numB) * factor;
      return (
        a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }) *
        factor
      );
    });
    tbody.append(...rows);
    table.dispatchEvent(new Event('notion-sorted', { bubbles: true }));
    headers.forEach((header, idx) => {
      if (idx === index) header.setAttribute('aria-sort', direction);
      else header.removeAttribute('aria-sort');
    });
  };

  headers.forEach((header, index) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'notion-table-sort';
    button.append(...Array.from(header.childNodes));
    button.addEventListener('click', () => {
      const next =
        header.getAttribute('aria-sort') === 'ascending'
          ? 'descending'
          : 'ascending';
      sortBy(index, next);
    });
    header.append(button);
  });
}

const ROWS =
  '.notion-table > tbody > tr, .notion-gallery-item, .notion-board-item, .notion-database-list-items > li';

/** Longer lists can be searched. */
const SEARCH_FROM = 10;
/** Show this many rows at first, and as many more at each press of the button. */
const PAGE = 50;

/** Make the rows of a view searchable, and show long lists bit by bit. */
export function initRows(view: HTMLElement): void {
  const lists = new Map<
    HTMLElement,
    { rows: HTMLElement[]; limit: number; more?: HTMLButtonElement }
  >();
  const rows = Array.from(view.querySelectorAll<HTMLElement>(ROWS)).filter(
    row => !row.closest('.notion-chart-data')
  );
  rows.forEach(row => {
    const list = row.parentElement!;
    if (!lists.has(list)) lists.set(list, { rows: [], limit: PAGE });
    lists.get(list)!.rows.push(row);
  });
  if (rows.length < SEARCH_FROM) return;

  const texts = new Map(
    rows.map(row => [row, (row.textContent ?? '').toLocaleLowerCase()])
  );
  const search = document.createElement('input');
  search.type = 'search';
  search.className = 'notion-search';
  search.placeholder = window.foldshipContent.search;
  search.setAttribute('aria-label', window.foldshipContent.search);
  const note = document.createElement('p');
  note.className = 'notion-database-note';
  note.setAttribute('role', 'status');

  const update = () => {
    const words = search.value.toLocaleLowerCase().split(/\s+/).filter(Boolean);
    let found = 0;
    lists.forEach((list, element) => {
      let count = 0;
      // In the order on the page, which sorting changes.
      (Array.from(element.children) as HTMLElement[]).forEach(row => {
        const matches = words.every(word => texts.get(row)?.includes(word));
        if (matches) count += 1;
        row.hidden = !matches;
        // Hidden by the stylesheet, and only on the screen: paper has room for all.
        row.classList.toggle('is-later', matches && count > list.limit);
      });
      if (list.more) list.more.hidden = count <= list.limit;
      const group = element.closest<HTMLElement>('.notion-group');
      if (group) group.hidden = !count;
      found += count;
    });
    note.textContent = found ? '' : window.foldshipContent.none;
  };

  lists.forEach((list, element) => {
    if (list.rows.length <= PAGE) return;
    const more = document.createElement('button');
    more.type = 'button';
    more.className = 'notion-more';
    more.textContent = window.foldshipContent.more;
    more.addEventListener('click', () => {
      list.limit += PAGE;
      update();
    });
    list.more = more;
    (element.closest('.notion-table-wrap') ?? element).after(more);
  });
  search.addEventListener('input', update);
  view.addEventListener('notion-sorted', update);
  const title = view.querySelector(
    ':scope > .notion-database-title, :scope > .notion-dashboard-title'
  );
  if (title) title.after(search, note);
  else view.prepend(search, note);
  update();
}

/** The views of a database: its tabs, the parts of a dashboard, or the database itself. */
function views(database: HTMLElement): HTMLElement[] {
  const parts = Array.from(
    database.querySelectorAll<HTMLElement>(
      '.notion-panel, .notion-dashboard-widget'
    )
  );
  return parts.length
    ? parts.filter(part => !part.querySelector('.notion-dashboard-widget'))
    : [database];
}

export function start(): void {
  document.querySelectorAll<HTMLElement>('.notion-tabs').forEach(initTabs);
  document
    .querySelectorAll<HTMLElement>('.notion-calendar')
    .forEach(initCalendar);
  document
    .querySelectorAll<HTMLTableElement>('.notion-database .notion-table')
    .forEach(initSortableTable);
  document
    .querySelectorAll<HTMLElement>('.notion-database')
    .forEach(database => views(database).forEach(initRows));
  window.addEventListener('hashchange', reveal);
  // On the document, so it also works for content that a theme loads later.
  document.addEventListener('click', prepare, true);
  reveal();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', start);
} else {
  start();
}
