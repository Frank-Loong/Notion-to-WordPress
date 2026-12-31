import katex from 'katex';
import { beforeEach, describe, expect, test, vi } from 'vitest';
import {
  libraries,
  renderDiagrams,
  renderFormulas,
  start,
} from './MathRenderer';

const SOURCES = {
  mermaid: [
    'https://cdn.example/mermaid.js',
    'https://site.example/mermaid.js',
  ],
  katex: 'https://site.example/katex.js',
  mhchem: 'https://site.example/mhchem.js',
  styles: 'https://site.example/katex.css',
  formulaError: 'Formula error',
  diagramError: 'Diagram error',
};

const add = (
  tag: string,
  className: string,
  data: Record<string, string>,
  text: string
) => {
  const element = document.createElement(tag);
  element.className = className;
  Object.assign(element.dataset, data);
  element.textContent = text;
  document.body.append(element);
  return element;
};
const formula = (expression: string, mode = 'block') =>
  add(
    'div',
    `notion-equation notion-equation-${mode}`,
    { expression },
    `$${expression}$`
  );
const diagram = (originalCode: string) =>
  add('pre', 'mermaid', { originalCode }, originalCode);

/** Records what the page loads. "answer" plays the script and tells whether it arrived. */
function network(answer: (url: string) => boolean): string[] {
  const requested: string[] = [];
  vi.spyOn(document.head, 'append').mockImplementation((...nodes) => {
    const node = nodes[0] as HTMLScriptElement & HTMLLinkElement;
    requested.push(node.src || node.href);
    if (node.src) {
      const event = answer(node.src) ? node.onload : node.onerror;
      void Promise.resolve().then(() =>
        (event as (event: Event) => void)(new Event('done'))
      );
    }
  });
  return requested;
}

const fakeMermaid = (
  render = vi.fn().mockResolvedValue({ svg: '<svg></svg>' })
) => ({ initialize: vi.fn(), render });

beforeEach(() => {
  document.body.replaceChildren();
  window.foldshipRender = SOURCES;
  libraries.katex = katex;
  delete libraries.mermaid;
});

describe('formulas', () => {
  beforeEach(() => {
    network(() => true);
  });

  test.each([
    ['inline', String.raw`E=mc^2`],
    ['block', String.raw`\begin{aligned}a&=b+c\\&=d\end{aligned}`],
    ['block', String.raw`\begin{pmatrix}1&2\\3&4\end{pmatrix}`],
    ['block', String.raw`\text{速度} = \frac{s}{t}`],
  ])('draws %s formula %s', async (mode, expression) => {
    const element = formula(expression, mode);
    await renderFormulas([element]);
    expect(element.querySelector('.katex')).not.toBeNull();
    expect(element.querySelector('.katex-display') !== null).toBe(
      mode === 'block'
    );
    expect(element.dataset.rendered).toBe('true');
  });

  test('reads the text of posts that lack the attribute', async () => {
    const element = add('span', 'notion-equation-inline', {}, '$x^2$');
    await renderFormulas([element]);
    expect(element.querySelector('annotation')?.textContent).toBe('x^2');
  });

  test('keeps the source of an invalid formula', async () => {
    const source = String.raw`\unknown{<img src=x onerror=alert(1)>}`;
    const element = formula(source);
    await renderFormulas([element]);
    expect(element.textContent).toBe(source);
    expect(element.querySelector('img')).toBeNull();
    expect(element.classList.contains('katex-error')).toBe(true);
    expect(element.title).toBe('Formula error');
  });
});

test('formulas use the copies on this site when the CDN did not deliver', async () => {
  delete libraries.katex;
  const chemical = formula(String.raw`\ce{2H2 + O2 -> 2H2O}`);
  const plain = formula('x^2');
  const requested = network(url => {
    libraries.katex = katex;
    if (url === SOURCES.mhchem) {
      Reflect.apply(Reflect.get(katex, '__defineMacro') as () => void, null, [
        '\\ce',
        String.raw`\text{#1}`,
      ]);
    }
    return true;
  });
  await renderFormulas([chemical, plain]);
  expect(requested).toEqual([SOURCES.katex, SOURCES.mhchem, SOURCES.styles]);
  expect(chemical.querySelector('.katex')).not.toBeNull();
  expect(chemical.classList.contains('katex-error')).toBe(false);
  expect(plain.querySelector('.katex')).not.toBeNull();
});

describe('diagrams', () => {
  test('are drawn from their source, one after another, also after an error', async () => {
    const order: string[] = [];
    libraries.mermaid = fakeMermaid(
      vi.fn(async (_id: string, source: string) => {
        order.push(`start ${source}`);
        await Promise.resolve();
        order.push(`end ${source}`);
        if (source === 'broken <b>') throw new Error('Parse error on line 2');
        return { svg: '<svg></svg>' };
      })
    );
    const broken = diagram('broken <b>');
    const good = diagram('graph LR\n  A <--> B');
    good.textContent = 'changed by the theme';
    await renderDiagrams([broken, good]);

    expect(order).toEqual([
      'start broken <b>',
      'end broken <b>',
      'start graph LR\n  A <--> B',
      'end graph LR\n  A <--> B',
    ]);
    expect([...broken.children].map(node => node.textContent)).toEqual([
      'Diagram error',
      'Parse error on line 2',
      'broken <b>',
    ]);
    expect(broken.className).toBe('mermaid mermaid-error');
    expect(good.querySelector('svg')).not.toBeNull();
    expect(good.className).toBe('mermaid mermaid-rendered');
  });

  test.each([
    ['rgb(33, 33, 33)', 'default', {}],
    ['rgb(230, 230, 230)', 'dark', { pie1: '#3f5f9e', cScale0: '#3f5f9e' }],
  ])('next to %s text use the %s theme', async (color, theme, colors) => {
    const mermaid = fakeMermaid();
    libraries.mermaid = mermaid;
    document.body.style.color = color;
    await renderDiagrams([diagram('graph LR')]);
    document.body.style.color = '';
    expect(mermaid.initialize).toHaveBeenCalledWith(
      expect.objectContaining({
        theme,
        themeVariables: expect.objectContaining(colors) as object,
        securityLevel: 'strict',
      })
    );
  });

  test('keep their text readable on a color of the author', async () => {
    const node = (fill: string): string =>
      `<g class="node"><rect style="fill: ${fill}"></rect><foreignObject><span class="nodeLabel" style="color: rgb(204, 204, 204)">Text</span></foreignObject></g>`;
    libraries.mermaid = fakeMermaid(
      vi.fn(() =>
        Promise.resolve({
          svg: `<svg>${node('rgb(255, 255, 221)')}${node('rgb(34, 34, 51)')}</svg>`,
        })
      )
    );
    const element = diagram('graph LR');
    await renderDiagrams([element]);
    expect(
      [...element.querySelectorAll<HTMLElement>('.nodeLabel')].map(
        label => label.style.color
      )
    ).toEqual(['rgb(31, 31, 31)', 'rgb(204, 204, 204)']);
  });

  test('use the copy on this site when the CDN did not deliver', async () => {
    const element = diagram('graph LR');
    const requested = network(url => {
      if (url !== SOURCES.mermaid[1]) return false;
      libraries.mermaid = fakeMermaid();
      return true;
    });
    await renderDiagrams([element]);
    expect(requested).toEqual(SOURCES.mermaid);
    expect(element.querySelector('svg')).not.toBeNull();
  });

  test('stay readable when Mermaid cannot be loaded', async () => {
    const element = diagram('graph LR');
    network(() => false);
    await renderDiagrams([element]);
    expect(element.textContent).toBe('graph LR');
  });

  test('are loaded when they come close to the visible part of the page', () => {
    let scroll!: (entries: { isIntersecting: boolean }[]) => void;
    const disconnect = vi.fn();
    Object.assign(window, {
      IntersectionObserver: class {
        observe = vi.fn();
        disconnect = disconnect;
        constructor(callback: typeof scroll) {
          scroll = callback;
        }
      },
    });
    const requested = network(() => false);
    diagram('graph LR');
    start();
    scroll([{ isIntersecting: false }]);
    expect(requested).toEqual([]);
    scroll([{ isIntersecting: true }]);
    expect(requested).toEqual([SOURCES.mermaid[0]]);
    expect(disconnect).toHaveBeenCalledTimes(1);
  });
});
