import { beforeEach, describe, expect, test, vi } from 'vitest';
import { initCalendar, initTabs, reveal } from './Content';

const all = (selector: string) =>
  Array.from(document.querySelectorAll<HTMLElement>(selector));

beforeEach(() => {
  window.foldshipContent = { previous: 'Previous', next: 'Next' };
  window.location.hash = '';
  Element.prototype.scrollIntoView = vi.fn();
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
