const KATEX_OPTIONS = {
  displayMode: false,
  throwOnError: true,
  errorColor: '#cc0000',
  strict: 'warn',
  trust: false,
  macros: { '\\f': '#1f(#2)' },
};

const MERMAID_CONFIG = {
  startOnLoad: false,
  // Diagrams come from page content: no scripts, no event handlers.
  securityLevel: 'strict',
  fontFamily: 'Arial, sans-serif',
  fontSize: 14,
  flowchart: { useMaxWidth: true, htmlLabels: true },
  sequence: { useMaxWidth: true, wrap: true },
};

const MATH_SELECTORS =
  '.notion-equation, .katex-math, .math-expression, [data-math], .wp-block-notion-math';
const CHEM_SELECTORS = '.notion-chemistry, .chemistry, [data-chemistry]';
const MERMAID_SELECTORS =
  'pre.mermaid, .mermaid, .notion-mermaid, .mermaid-chart, .diagram, [data-mermaid], .wp-block-notion-mermaid';

const TEXTS = /^(?!zh)./.test(document.documentElement.lang)
  ? {
      formula: 'This formula could not be rendered. Its source is shown.',
      loading: 'Rendering diagram…',
      diagram: 'This diagram could not be rendered',
      unknown: 'Unknown error',
    }
  : {
      formula: '公式暂时无法渲染，已保留原始表达式',
      loading: '正在渲染图表...',
      diagram: '图表渲染错误',
      unknown: '未知错误',
    };

/** Whether the text around the diagram is light, which means that the page is dark. */
function isDark(element: Element): boolean {
  const [r, g, b] = (
    window
      .getComputedStyle(element.parentElement ?? element)
      .color.match(/[\d.]+/g) || ['0', '0', '0']
  ).map(Number);
  return 0.299 * r + 0.587 * g + 0.114 * b > 150;
}

export class MathRenderer {
  private static instance: MathRenderer | null = null;
  private static readonly MAX_RETRY_ATTEMPTS = 25;
  private static readonly RETRY_INTERVAL_MS = 200;

  public katexLoaded = false;
  private mermaidInitialized = false;
  private mermaidRenderQueue: Promise<void> = Promise.resolve();
  private retryTimer: number | null = null;
  private retryAttempts = 0;
  private readonly fallbacks = new Set<string>();

  constructor() {
    if (MathRenderer.instance) {
      return MathRenderer.instance;
    }
    MathRenderer.instance = this;
  }

  public static getInstance(): MathRenderer {
    if (!MathRenderer.instance) {
      MathRenderer.instance = new MathRenderer();
    }
    return MathRenderer.instance;
  }

  public resetRetryState(): void {
    if (this.retryTimer !== null) {
      window.clearTimeout(this.retryTimer);
      this.retryTimer = null;
    }
    this.retryAttempts = 0;
    this.mermaidRenderQueue = Promise.resolve();
  }

  public detectAndRender(): void {
    const mathElements = Array.from(
      document.querySelectorAll<HTMLElement>(MATH_SELECTORS)
    );
    const chemElements = Array.from(
      document.querySelectorAll<HTMLElement>(CHEM_SELECTORS)
    );
    const mermaidElements = Array.from(
      document.querySelectorAll<HTMLElement>(MERMAID_SELECTORS)
    );

    let needsRetry = false;

    if (window.katex) {
      this.katexLoaded = true;
      mathElements.forEach(el => this.renderMathElement(el));
      chemElements.forEach(el => this.renderChemistryElement(el));
      if (
        mathElements.some(
          el => el.getAttribute('data-chem-pending') === 'true'
        ) ||
        chemElements.some(el => el.getAttribute('data-chem-pending') === 'true')
      ) {
        needsRetry = true;
      }
    } else if (
      mathElements.some(el => el.getAttribute('data-rendered') !== 'true') ||
      chemElements.some(el => el.getAttribute('data-rendered') !== 'true')
    ) {
      needsRetry = true;
    }

    if (window.mermaid) {
      if (!this.mermaidInitialized && mermaidElements.length > 0) {
        window.mermaid.initialize({
          ...MERMAID_CONFIG,
          theme: isDark(mermaidElements[0]) ? 'dark' : 'default',
        });
        this.mermaidInitialized = true;
      }
      mermaidElements.forEach(el => this.renderMermaidElement(el));
    } else if (
      mermaidElements.some(
        el =>
          !el.getAttribute('data-rendered') &&
          !el.classList.contains('mermaid-rendering')
      )
    ) {
      needsRetry = true;
    }

    if (needsRetry) {
      this.loadFallbacks();
      this.scheduleRetry();
    } else {
      this.resetRetryState();
    }
  }

  /** Load the plugin's own copy of a library that its CDN did not deliver. */
  private loadFallbacks(): void {
    if (document.readyState !== 'complete') return; // Still loading.
    if (!window.katex) {
      this.loadScript(window.ntwp_katex_fallback?.url);
    } else if (document.querySelector('[data-chem-pending="true"]')) {
      // Extends KaTeX, so it can only follow.
      this.loadScript(window.ntwp_mhchem_fallback?.url);
    }
    if (!window.mermaid) {
      this.loadScript(window.ntwp_mermaid_fallback?.url);
    }
  }

  private loadScript(url?: string): void {
    if (!url || this.fallbacks.has(url)) return;
    this.fallbacks.add(url);
    const script = document.createElement('script');
    script.src = url;
    script.onload = () => {
      this.retryAttempts = 0;
      this.detectAndRender();
    };
    document.head.append(script);
  }

  private scheduleRetry(): void {
    if (
      this.retryTimer !== null ||
      this.retryAttempts >= MathRenderer.MAX_RETRY_ATTEMPTS
    ) {
      return;
    }
    this.retryAttempts += 1;
    this.retryTimer = window.setTimeout(() => {
      this.retryTimer = null;
      this.detectAndRender();
    }, MathRenderer.RETRY_INTERVAL_MS);
  }

  private isChemPendingError(
    expression: string,
    error: unknown,
    forceChem = false
  ): boolean {
    const msg = (error as Error)?.message || '';
    return (
      (forceChem || /\\(?:ce|pu)\b/.test(expression)) &&
      /Undefined control sequence:\s*\\(?:ce|pu)/i.test(msg)
    );
  }

  public renderMathElement(element: HTMLElement): void {
    if (!window.katex) return;
    this.katexLoaded = true;

    if (
      element.classList.contains('katex-rendered') ||
      element.getAttribute('data-rendered') === 'true'
    ) {
      return;
    }

    const expression =
      element.getAttribute('data-expression') ||
      element.getAttribute('data-math') ||
      element.textContent ||
      element.innerHTML;

    if (!expression || expression.trim() === '') return;

    const raw = expression.trim();
    const isDisplayDelimited = raw.startsWith('$$') && raw.endsWith('$$');
    const isInlineDelimited =
      !isDisplayDelimited && raw.startsWith('$') && raw.endsWith('$');
    const normalized = isDisplayDelimited
      ? raw.slice(2, -2).trim()
      : isInlineDelimited
        ? raw.slice(1, -1).trim()
        : raw;

    const isInline =
      element.classList.contains('inline') ||
      element.classList.contains('notion-equation-inline') ||
      element.classList.contains('katex-inline') ||
      element.hasAttribute('data-inline') ||
      isInlineDelimited;

    try {
      element.setAttribute('data-expression', expression);
      window.katex.render(normalized, element, {
        ...KATEX_OPTIONS,
        displayMode: isDisplayDelimited || !isInline,
      });
      element.classList.add('katex-rendered');
      if (element.classList.contains('katex-error')) {
        element.removeAttribute('title');
      }
      element.classList.remove('katex-error');
      element.removeAttribute('data-chem-pending');
      element.setAttribute('data-rendered', 'true');
    } catch (error) {
      element.textContent = expression;
      element.setAttribute('data-rendered', 'false');
      if (this.isChemPendingError(normalized, error)) {
        element.setAttribute('data-chem-pending', 'true');
      } else {
        element.removeAttribute('data-chem-pending');
      }
      element.setAttribute('title', TEXTS.formula);
      element.classList.remove('katex-rendered');
      element.classList.add('katex-error');
    }
  }

  public renderChemistryElement(element: HTMLElement): void {
    if (!window.katex || element.getAttribute('data-rendered') === 'true') {
      return;
    }
    this.katexLoaded = true;

    const expression =
      element.getAttribute('data-chemistry') ||
      element.getAttribute('data-chem') ||
      element.textContent;

    if (!expression || expression.trim() === '') return;

    const chemExpression = expression.startsWith('\\ce{')
      ? expression
      : `\\ce{${expression}}`;

    try {
      element.setAttribute('data-chemistry', expression);
      window.katex.render(chemExpression, element, {
        ...KATEX_OPTIONS,
        displayMode: false,
      });
      element.classList.add('chemistry-rendered');
      if (element.classList.contains('chemistry-error')) {
        element.removeAttribute('title');
      }
      element.classList.remove('chemistry-error');
      element.removeAttribute('data-chem-pending');
      element.setAttribute('data-rendered', 'true');
    } catch (error) {
      element.textContent = expression;
      element.setAttribute('data-rendered', 'false');
      if (this.isChemPendingError(chemExpression, error, true)) {
        element.setAttribute('data-chem-pending', 'true');
      } else {
        element.removeAttribute('data-chem-pending');
      }
      element.setAttribute('title', TEXTS.formula);
      element.classList.remove('chemistry-rendered');
      element.classList.add('chemistry-error');
    }
  }

  public renderMermaidElement(element: HTMLElement): void {
    if (
      !window.mermaid ||
      element.getAttribute('data-rendered') === 'true' ||
      element.classList.contains('mermaid-rendering')
    ) {
      return;
    }

    const rawDiagram =
      element.getAttribute('data-original-code') ||
      element.getAttribute('data-mermaid') ||
      element.getAttribute('data-code') ||
      element.getAttribute('data-diagram') ||
      element.textContent ||
      '';
    const diagram = rawDiagram.trim();

    if (!diagram) return;
    if (!element.getAttribute('data-original-code')) {
      element.setAttribute('data-original-code', diagram);
    }

    const id = `mermaid-${Date.now()}-${Math.random().toString(36).substring(2, 9)}`;
    element.classList.remove('mermaid-error');
    element.classList.add('mermaid-rendering');
    element.textContent = TEXTS.loading;

    const task = this.mermaidRenderQueue
      .then(() => window.mermaid!.render(id, diagram))
      .then(result => {
        const svgMarkup = typeof result === 'string' ? result : result?.svg;
        if (!svgMarkup) {
          throw new Error('Mermaid 未返回有效 SVG');
        }
        element.innerHTML = svgMarkup;
        element.classList.remove('mermaid-rendering');
        element.classList.add('mermaid-rendered');
        element.setAttribute('data-rendered', 'true');
        const svg = element.querySelector('svg');
        if (svg) {
          svg.style.display = 'block';
          svg.style.width = '100%';
          svg.style.height = 'auto';
          svg.style.margin = '0 auto';
          svg.style.overflow = 'visible';
          svg.style.verticalAlign = 'middle';
          svg.style.fill = 'initial';
          if (!svg.style.maxWidth) {
            svg.style.maxWidth = '100%';
          }
        }
      })
      .catch(error => {
        element.classList.remove('mermaid-rendering');
        element.classList.add('mermaid-error');
        element.setAttribute('data-rendered', 'false');
        element.replaceChildren();

        const box = document.createElement('div');
        box.className = 'mermaid-error-box';

        const title = document.createElement('strong');
        title.textContent = TEXTS.diagram;

        const msg = document.createElement('small');
        msg.textContent = (error as Error)?.message || TEXTS.unknown;

        const source = document.createElement('pre');
        source.className = 'mermaid-error-source';
        source.textContent = diagram;

        box.append(title, document.createElement('br'), msg, source);
        element.appendChild(box);
      });

    this.mermaidRenderQueue = task.then(
      () => undefined,
      () => undefined
    );
  }
}

export const mathRenderer = MathRenderer.getInstance();

const triggerRender = () => mathRenderer.detectAndRender();

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', triggerRender);
} else {
  triggerRender();
}

window.addEventListener('load', triggerRender);
window.addEventListener('ntwp:mermaid-loaded', triggerRender);
window.addEventListener('ntwp:katex-loaded', triggerRender);

export default MathRenderer;
