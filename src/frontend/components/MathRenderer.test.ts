import { readFileSync } from 'fs';
import { resolve } from 'path';
import { runInNewContext } from 'vm';
import { mathRenderer } from './MathRenderer';

// Exercise the exact KaTeX and mhchem shipped in the plugin, without a CDN.
const katexSource = readFileSync(
  resolve(__dirname, '../../../assets/vendor/katex/katex.min.js'),
  'utf8'
);
const mhchemSource = readFileSync(
  resolve(__dirname, '../../../assets/vendor/katex/mhchem.min.js'),
  'utf8'
);
const createIsolatedKatex = () => {
  const ctx: {
    document: Document;
    module: { exports: any };
    exports: any;
    katex?: any;
  } = {
    document,
    module: { exports: {} },
    exports: {},
  };
  runInNewContext(katexSource, ctx);
  ctx.katex = ctx.module.exports;
  return ctx;
};
const katex = jest.requireActual('../../../assets/vendor/katex/katex.min.js');
runInNewContext(mhchemSource, { katex });

const flushPromises = () => new Promise(resolve => setTimeout(resolve, 0));

describe('Notion formula rendering', () => {
  const renderer = mathRenderer as any;

  beforeEach(() => {
    document.body.replaceChildren();
    renderer.resetRetryState();
    renderer.mermaidInitialized = false;
    (window as any).katex = katex;
    delete (window as any).mermaid;
    renderer.katexLoaded = true;
    jest.spyOn(console, 'error').mockImplementation(() => {});
    jest.spyOn(console, 'log').mockImplementation(() => {});
  });

  test.each([
    ['inline', String.raw`E=mc^2`],
    ['block', String.raw`\begin{aligned}a&=b+c\\&=d\end{aligned}`],
    ['block', String.raw`\begin{pmatrix}1&2\\3&4\end{pmatrix}`],
    ['block', String.raw`\ce{2H2 + O2 -> 2H2O}`],
  ])('renders %s formula %s with bundled KaTeX', (mode, expression) => {
    const element = document.createElement(mode === 'inline' ? 'span' : 'div');
    element.className = `notion-equation-${mode}`;
    element.setAttribute('data-expression', expression);
    renderer.renderMathElement(element);
    expect(element.querySelector('.katex')).not.toBeNull();
    expect(element.querySelector('.katex-error')).toBeNull();
    expect(element.getAttribute('data-rendered')).toBe('true');
    const html = element.innerHTML;
    renderer.renderMathElement(element);
    expect(element.innerHTML).toBe(html);
  });

  test('preserves invalid source safely and allows correction and retry', () => {
    const element = document.createElement('div');
    const invalid = String.raw`\unknowncommand{<img src=x onerror=alert(1)>}`;
    element.setAttribute('data-expression', invalid);
    renderer.renderMathElement(element);
    expect(element.textContent).toBe(invalid);
    expect(element.querySelector('img')).toBeNull();
    expect(element.getAttribute('data-rendered')).toBe('false');
    expect(element.classList.contains('katex-rendered')).toBe(false);
    element.setAttribute('data-expression', 'x^2');
    renderer.renderMathElement(element);
    expect(element.getAttribute('data-rendered')).toBe('true');
    expect(element.classList.contains('katex-error')).toBe(false);
  });

  test('chemistry rendering remains unchanged on repeated lifecycle events', () => {
    const element = document.createElement('span');
    element.setAttribute('data-chemistry', 'H2O');
    renderer.renderChemistryElement(element);
    expect(element.querySelector('.katex')).not.toBeNull();
    const html = element.innerHTML;
    renderer.renderChemistryElement(element);
    expect(element.innerHTML).toBe(html);
  });

  test('retries \\ce{...} formula in .notion-equation when mhchem loads after katex', () => {
    jest.useFakeTimers();
    const ctx = createIsolatedKatex();
    (window as any).katex = ctx.katex;

    const element = document.createElement('div');
    element.className = 'notion-equation';
    element.setAttribute('data-expression', String.raw`\ce{2H2O -> 2H2 + O2}`);
    document.body.appendChild(element);

    mathRenderer.detectAndRender();
    expect(element.getAttribute('data-rendered')).toBe('false');
    expect(element.getAttribute('data-chem-pending')).toBe('true');

    runInNewContext(mhchemSource, { katex: ctx.katex });
    jest.advanceTimersByTime(250);

    expect(element.querySelector('.katex')).not.toBeNull();
    expect(element.getAttribute('data-rendered')).toBe('true');
    expect(element.classList.contains('katex-error')).toBe(false);
    expect(element.getAttribute('data-chem-pending')).toBeNull();
    jest.useRealTimers();
  });

  test('retries .notion-chemistry element when mhchem loads after katex', () => {
    jest.useFakeTimers();
    const ctx = createIsolatedKatex();
    (window as any).katex = ctx.katex;

    const element = document.createElement('span');
    element.className = 'notion-chemistry';
    element.setAttribute('data-chemistry', 'H2O');
    document.body.appendChild(element);

    mathRenderer.detectAndRender();
    expect(element.getAttribute('data-rendered')).toBe('false');
    expect(element.getAttribute('data-chem-pending')).toBe('true');

    runInNewContext(mhchemSource, { katex: ctx.katex });
    jest.advanceTimersByTime(250);

    expect(element.querySelector('.katex')).not.toBeNull();
    expect(element.getAttribute('data-rendered')).toBe('true');
    expect(element.classList.contains('chemistry-error')).toBe(false);
    expect(element.getAttribute('data-chem-pending')).toBeNull();
    jest.useRealTimers();
  });
});

describe('Notion Mermaid diagram rendering', () => {
  const renderer = mathRenderer as any;

  beforeEach(() => {
    document.body.replaceChildren();
    renderer.resetRetryState();
    renderer.mermaidInitialized = false;
    delete (window as any).mermaid;
    jest.useRealTimers();
  });

  afterEach(() => {
    renderer.resetRetryState();
    jest.useRealTimers();
  });

  test('selects and renders pre.mermaid produced by Content_Converter', async () => {
    const pre = document.createElement('pre');
    pre.id = 'notion-block-diagram';
    pre.className = 'mermaid notion-block notion-code';
    const source = 'graph TD\n  A[开始] --> B[结束]';
    pre.setAttribute('data-original-code', source);
    pre.textContent = source;
    document.body.appendChild(pre);

    const initialize = jest.fn();
    const render = jest
      .fn()
      .mockResolvedValue({ svg: '<svg id="ok"><text>diagram</text></svg>' });
    window.mermaid = { initialize, render };

    mathRenderer.detectAndRender();
    await flushPromises();

    expect(initialize).toHaveBeenCalledTimes(1);
    expect(render).toHaveBeenCalledWith(
      expect.stringMatching(/^mermaid-/),
      source
    );
    expect(pre.querySelector('svg')).not.toBeNull();
    expect(pre.classList.contains('mermaid-rendered')).toBe(true);
    expect(pre.getAttribute('data-rendered')).toBe('true');

    // Idempotency: repeated detectAndRender calls do not re-render.
    mathRenderer.detectAndRender();
    await flushPromises();
    expect(render).toHaveBeenCalledTimes(1);
  });

  test('prioritizes data-original-code and preserves angle brackets', async () => {
    const pre = document.createElement('pre');
    pre.className = 'mermaid';
    const original = 'flowchart LR\n  A[x < 1] <--> B[y > 2]';
    pre.setAttribute('data-original-code', original);
    pre.textContent = 'corrupted fallback text';
    document.body.appendChild(pre);

    const render = jest.fn().mockResolvedValue({ svg: '<svg></svg>' });
    window.mermaid = { initialize: jest.fn(), render };

    mathRenderer.renderMermaidElement(pre);
    await flushPromises();

    expect(render).toHaveBeenCalledWith(
      expect.stringMatching(/^mermaid-/),
      original
    );
    expect(pre.getAttribute('data-rendered')).toBe('true');
  });

  test('re-renders when mermaid loads later via ntwp:mermaid-loaded event', async () => {
    const pre = document.createElement('pre');
    pre.className = 'mermaid';
    pre.setAttribute('data-original-code', 'graph LR\n  A --> B');
    document.body.appendChild(pre);

    // Initially mermaid is unavailable.
    mathRenderer.detectAndRender();
    expect(pre.getAttribute('data-rendered')).toBeNull();

    const render = jest.fn().mockResolvedValue({ svg: '<svg></svg>' });
    window.mermaid = { initialize: jest.fn(), render };
    window.dispatchEvent(new Event('ntwp:mermaid-loaded'));
    await flushPromises();

    expect(render).toHaveBeenCalledTimes(1);
    expect(pre.getAttribute('data-rendered')).toBe('true');
  });

  test('retries bounded times until delayed mermaid global becomes available', async () => {
    jest.useFakeTimers();

    const pre = document.createElement('pre');
    pre.className = 'mermaid';
    pre.setAttribute('data-original-code', 'graph LR\n  A --> B');
    document.body.appendChild(pre);

    mathRenderer.detectAndRender();
    expect(pre.getAttribute('data-rendered')).toBeNull();

    const render = jest.fn().mockResolvedValue({ svg: '<svg></svg>' });
    window.mermaid = { initialize: jest.fn(), render };

    jest.advanceTimersByTime(250);
    for (let i = 0; i < 6; i += 1) {
      await Promise.resolve();
    }

    expect(render).toHaveBeenCalledTimes(1);
    expect(pre.getAttribute('data-rendered')).toBe('true');
  });

  test('preserves readable original source on Mermaid render error', async () => {
    const pre = document.createElement('pre');
    pre.className = 'mermaid';
    const brokenSource = 'graph TD\n  A -->';
    pre.setAttribute('data-original-code', brokenSource);
    document.body.appendChild(pre);

    window.mermaid = {
      initialize: jest.fn(),
      render: jest.fn().mockRejectedValue(new Error('Parse error on line 2')),
    };

    mathRenderer.renderMermaidElement(pre);
    await flushPromises();

    expect(pre.classList.contains('mermaid-error')).toBe(true);
    expect(pre.getAttribute('data-rendered')).toBe('false');
    expect(pre.textContent).toContain('图表渲染错误');
    expect(pre.textContent).toContain('Parse error on line 2');
    const sourceNode = pre.querySelector('.mermaid-error-source');
    expect(sourceNode).not.toBeNull();
    expect(sourceNode?.textContent).toBe(brokenSource);
  });

  test('neutralizes theme global svg sizing while preserving intrinsic max-width', async () => {
    const first = document.createElement('pre');
    first.className = 'mermaid';
    first.setAttribute('data-original-code', 'graph TD\n  A --> B');

    const second = document.createElement('pre');
    second.className = 'mermaid';
    second.setAttribute('data-original-code', 'sequenceDiagram\n  A->>B: hi');

    document.body.append(first, second);

    const render = jest
      .fn()
      .mockResolvedValueOnce({
        svg: '<svg id="s1" style="max-width: 247px;"></svg>',
      })
      .mockResolvedValueOnce({
        svg: '<svg id="s2"></svg>',
      });
    window.mermaid = { initialize: jest.fn(), render };

    mathRenderer.detectAndRender();
    await flushPromises();

    const svg1 = first.querySelector('svg')!;
    expect(svg1.style.display).toBe('block');
    expect(svg1.style.width).toBe('100%');
    expect(svg1.style.height).toBe('auto');
    expect(svg1.style.overflow).toBe('visible');
    expect(svg1.style.maxWidth).toBe('247px');

    const svg2 = second.querySelector('svg')!;
    expect(svg2.style.width).toBe('100%');
    expect(svg2.style.height).toBe('auto');
    expect(svg2.style.overflow).toBe('visible');
    expect(svg2.style.maxWidth).toBe('100%');
  });

  test('serializes multiple mermaid renders and continues after an error', async () => {
    const first = document.createElement('pre');
    first.className = 'mermaid';
    first.setAttribute('data-original-code', 'invalid diagram');

    const second = document.createElement('pre');
    second.className = 'mermaid';
    second.setAttribute('data-original-code', 'sequenceDiagram\n  A->>B: ok');

    document.body.append(first, second);

    const order: string[] = [];
    const render = jest.fn().mockImplementation(async (_id, code: string) => {
      order.push(`start:${code.split('\n')[0]}`);
      await new Promise(resolve => setTimeout(resolve, 10));
      if (code === 'invalid diagram') {
        order.push('fail:invalid');
        throw new Error('Syntax error');
      }
      order.push('end:sequenceDiagram');
      return { svg: '<svg id="seq"></svg>' };
    });
    window.mermaid = { initialize: jest.fn(), render };

    mathRenderer.detectAndRender();
    await new Promise(resolve => setTimeout(resolve, 50));

    expect(order).toEqual([
      'start:invalid diagram',
      'fail:invalid',
      'start:sequenceDiagram',
      'end:sequenceDiagram',
    ]);
    expect(first.classList.contains('mermaid-error')).toBe(true);
    expect(second.getAttribute('data-rendered')).toBe('true');
    expect(second.querySelector('#seq')).not.toBeNull();
  });

  test.each([
    ['rgb(33, 33, 33)', 'default'],
    ['rgb(230, 230, 230)', 'dark'],
  ])('draws diagrams for %s text with the %s theme', async (color, theme) => {
    document.body.style.color = color;
    const pre = document.createElement('pre');
    pre.className = 'mermaid';
    pre.setAttribute('data-original-code', 'graph LR\n  A --> B');
    document.body.append(pre);
    const initialize = jest.fn();
    const render = jest.fn().mockResolvedValue({ svg: '<svg></svg>' });
    window.mermaid = { initialize, render };

    mathRenderer.detectAndRender();
    await flushPromises();
    document.body.style.color = '';

    expect(initialize).toHaveBeenCalledWith(
      expect.objectContaining({ theme, securityLevel: 'strict' })
    );
  });

  test('loads the bundled library once when the CDN did not deliver it', () => {
    const pre = document.createElement('pre');
    pre.className = 'mermaid';
    pre.setAttribute('data-original-code', 'graph LR\n  A --> B');
    document.body.append(pre);
    window.ntwp_mermaid_fallback = { url: 'https://example.com/mermaid.js' };

    mathRenderer.detectAndRender();
    mathRenderer.detectAndRender();

    const scripts = document.head.querySelectorAll(
      'script[src="https://example.com/mermaid.js"]'
    );
    expect(scripts).toHaveLength(1);
    scripts.forEach(script => script.remove());
    delete window.ntwp_mermaid_fallback;
  });
});
