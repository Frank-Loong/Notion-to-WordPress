import { beforeEach, describe, expect, test, vi } from 'vitest';
import {
  initCalendar,
  initSortableTable,
  initTabs,
  prepare,
  reveal,
} from './Content';

const all = (selector: string) =>
  Array.from(document.querySelectorAll<HTMLElement>(selector));

const scroll = vi.fn();

beforeEach(() => {
  window.foldshipContent = { previous: 'Previous', next: 'Next' };
  window.location.hash = '';
  Element.prototype.scrollIntoView = scroll.mockClear();
});

describe('tabs', () => {
  const panel = (id: string, title: string, content: string) =>
    `<section class="notion-panel" id="${id}"><div class="notion-tab-title">${title}</div>${content}</section>`;
  const visible = () => all('.notion-panel:not([hidden])').map(({ id }) => id);

  beforeEach(() => {
    document.body.innerHTML = `<div class="notion-tabs">${panel('a', '<i>One</i>', '<p>1</p>')}${panel('b', 'Two', '<details><summary>More</summary><h2 id="deep">2</h2></details>')}</div>`;
    initTabs(all('.notion-tabs')[0]);
  });

  test('show one section at a time', () => {
    const tabs = all('[role=tab]');
    expect(tabs.map(tab => tab.innerHTML)).toEqual(['<i>One</i>', 'Two']);
    expect(all('.notion-tab-title')).toHaveLength(0);
    expect(visible()).toEqual(['a']);
    tabs[1].click();
    expect(visible()).toEqual(['b']);
    expect(tabs.map(tab => tab.getAttribute('aria-selected'))).toEqual([
      'false',
      'true',
    ]);
  });

  test('follow the arrow keys', () => {
    const [first, second] = all('[role=tab]');
    first.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft' }));
    expect(visible()).toEqual(['b']);
    expect(document.activeElement).toBe(second);
    second.dispatchEvent(new KeyboardEvent('keydown', { key: 'Home' }));
    expect(visible()).toEqual(['a']);
  });

  test('open for a link that leads into them', () => {
    window.location.hash = '#deep';
    document.querySelector('details')!.className = 'notion-block';
    reveal();
    expect(visible()).toEqual(['b']);
    expect(document.querySelector('details')!.open).toBe(true);
  });
});

test('links to other parts of the page change nothing', () => {
  document.body.innerHTML =
    '<details><summary>Theme</summary><p id="menu"></p></details>';
  window.location.hash = '#menu';
  reveal();
  expect(document.querySelector('details')!.open).toBe(false);
});

describe('a heading with another ID', () => {
  const id = 'notion-block-1';

  beforeEach(() => {
    document.body.innerHTML = `<a href="#${id}"><b>Link</b></a><a href="https://example.com/#${id}">Elsewhere</a><h2 id="toc-1" class="notion-block ${id}">Title</h2>`;
  });

  test('is found when the page opens', () => {
    window.location.hash = `#${id}`;
    reveal();
    expect(document.getElementById(id)!.parentElement!.id).toBe('toc-1');
    expect(scroll).toHaveBeenCalledOnce();
  });

  test('is ready before the theme handles the click', () => {
    document.addEventListener('click', prepare, true);
    document.body.onclick = event => event.preventDefault();
    all('a')[1].click();
    expect(document.getElementById(id)).toBeNull();
    all('b')[0].click();
    all('b')[0].click();
    expect(all(`#${id}`)).toHaveLength(1);
    document.removeEventListener('click', prepare, true);
  });
});

describe('calendar', () => {
  const start = (...months: string[]) => {
    document.body.innerHTML = `<div class="notion-calendar">${months.map(month => `<table data-month="${month}"></table>`).join('')}</div>`;
    initCalendar(all('.notion-calendar')[0]);
  };
  const visible = () =>
    all('table:not([hidden])').map(({ dataset }) => dataset.month);
  const year = new Date().getFullYear();

  test('starts with the next month that has entries', () => {
    start(`${year - 1}-01`, `${year + 1}-01`, `${year + 2}-01`);
    expect(visible()).toEqual([`${year + 1}-01`]);
    const [previous, next] = all('button') as HTMLButtonElement[];
    previous.click();
    expect(visible()).toEqual([`${year - 1}-01`]);
    expect(previous.disabled).toBe(true);
    next.click();
    next.click();
    expect(next.disabled).toBe(true);
  });

  test('starts with the last month when all are over', () => {
    start('2020-01', '2020-02');
    expect(visible()).toEqual(['2020-02']);
  });

  test('needs no buttons for one month', () => {
    start('2020-01');
    expect(all('button')).toHaveLength(0);
  });
});

describe('sortable database table', () => {
  beforeEach(() => {
    document.body.innerHTML = `
      <div class="notion-database">
        <table class="notion-table">
          <thead><tr><th>Item</th><th>Price</th></tr></thead>
          <tbody>
            <tr><td>Banana</td><td>$100</td></tr>
            <tr><td>Apple</td><td>$20</td></tr>
            <tr><td>Cherry</td><td></td></tr>
          </tbody>
        </table>
      </div>`;
    initSortableTable(document.querySelector('table')!);
  });

  const col = (index: number) =>
    Array.from(document.querySelectorAll<HTMLTableRowElement>('tbody tr')).map(
      row => row.cells[index].textContent
    );

  test('sorts text ascending and descending', () => {
    const [itemButton] = all('.notion-table-sort');
    itemButton.click();
    expect(col(0)).toEqual(['Apple', 'Banana', 'Cherry']);
    expect(all('th')[0].getAttribute('aria-sort')).toBe('ascending');

    itemButton.click();
    expect(col(0)).toEqual(['Cherry', 'Banana', 'Apple']);
    expect(all('th')[0].getAttribute('aria-sort')).toBe('descending');
  });

  test('sorts by the value the server provides, not by its text', () => {
    all('tbody tr').forEach((row, index) => {
      row.children[1].setAttribute('data-sort', String(10 - index));
    });
    const before = all('tbody tr').map(row => row.textContent);
    all('.notion-table-sort')[1].click();
    expect(all('tbody tr').map(row => row.textContent)).toEqual(
      before.reverse()
    );
  });

  test('sorts currency numerically and keeps empty cells last', () => {
    const [, priceButton] = all('.notion-table-sort');
    priceButton.click();
    expect(col(1)).toEqual(['$20', '$100', '']);
    expect(all('th')[1].getAttribute('aria-sort')).toBe('ascending');

    priceButton.click();
    expect(col(1)).toEqual(['$100', '$20', '']);
    expect(all('th')[1].getAttribute('aria-sort')).toBe('descending');
  });
});
