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
  theme: 'default',
  securityLevel: 'loose',
  fontFamily: 'Arial, sans-serif',
  fontSize: 14,
  flowchart: { useMaxWidth: true, htmlLabels: true },
  sequence: { useMaxWidth: true, wrap: true },
};

export class MathRenderer {
  private static instance: MathRenderer | null = null;
  public katexLoaded = false;
  private mermaidInitialized = false;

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

  public detectAndRender(): void {
    if (window.katex) {
      this.katexLoaded = true;
      document
        .querySelectorAll<HTMLElement>(
          '.notion-equation, .katex-math, .math-expression, [data-math], .wp-block-notion-math'
        )
        .forEach(el => this.renderMathElement(el));

      document
        .querySelectorAll<HTMLElement>(
          '.notion-chemistry, .chemistry, [data-chemistry]'
        )
        .forEach(el => this.renderChemistryElement(el));
    }

    if (window.mermaid) {
      if (!this.mermaidInitialized) {
        window.mermaid.initialize(MERMAID_CONFIG);
        this.mermaidInitialized = true;
      }
      document
        .querySelectorAll<HTMLElement>(
          '.notion-mermaid, .mermaid-chart, .diagram, [data-mermaid], .wp-block-notion-mermaid'
        )
        .forEach(el => this.renderMermaidElement(el));
    }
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
      element.setAttribute('data-rendered', 'true');
    } catch {
      element.textContent = expression;
      element.setAttribute('data-rendered', 'false');
      element.setAttribute('title', '公式暂时无法渲染，已保留原始表达式');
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
      element.setAttribute('data-rendered', 'true');
    } catch {
      element.textContent = expression;
      element.setAttribute('data-rendered', 'false');
      element.setAttribute('title', '公式暂时无法渲染，已保留原始表达式');
      element.classList.remove('chemistry-rendered');
      element.classList.add('chemistry-error');
    }
  }

  private renderMermaidElement(element: HTMLElement): void {
    if (!window.mermaid || element.getAttribute('data-rendered') === 'true') {
      return;
    }

    const diagram =
      element.textContent ||
      element.getAttribute('data-mermaid') ||
      element.getAttribute('data-code') ||
      element.getAttribute('data-diagram') ||
      element.innerHTML;

    if (!diagram || diagram.trim() === '') return;

    const id = `mermaid-${Date.now()}-${Math.random().toString(36).substring(2, 9)}`;
    element.classList.add('mermaid-rendering');
    element.innerHTML = '<div class="mermaid-loading">正在渲染图表...</div>';

    window.mermaid
      .render(id, diagram)
      .then(result => {
        element.innerHTML = result.svg;
        element.classList.remove('mermaid-rendering');
        element.classList.add('mermaid-rendered');
        element.setAttribute('data-rendered', 'true');
        const svg = element.querySelector('svg');
        if (svg) {
          svg.style.maxWidth = '100%';
          svg.style.height = 'auto';
        }
      })
      .catch(error => {
        element.classList.remove('mermaid-rendering');
        element.classList.add('mermaid-error');
        element.replaceChildren();
        const box = document.createElement('div');
        box.style.cssText =
          'color:#cc0000;background:#ffe6e6;padding:10px;border-radius:5px;border:1px solid #ffcccc;';
        const title = document.createElement('strong');
        title.textContent = '图表渲染错误';
        const msg = document.createElement('small');
        msg.textContent = (error as Error)?.message || '未知错误';
        box.append(title, document.createElement('br'), msg);
        element.appendChild(box);
      });
  }
}

export const mathRenderer = MathRenderer.getInstance();

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () =>
    mathRenderer.detectAndRender()
  );
} else {
  mathRenderer.detectAndRender();
}

export default MathRenderer;
