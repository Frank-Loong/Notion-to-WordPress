/**
 * Draws the formulas and diagrams of imported pages.
 *
 * WordPress loads KaTeX together with the page. Mermaid is far larger, so it is
 * loaded when a diagram comes close to the visible part of the page.
 */
import type katex from 'katex';
import type mermaid from 'mermaid';

/** What the scripts of the libraries leave in the page. */
export const libraries = window as unknown as {
  katex?: Pick<typeof katex, 'render'>;
  mermaid?: Pick<typeof mermaid, 'initialize' | 'render'>;
};

const CHEMISTRY = /\\(?:ce|pu)\b/;

/** Resolves once every script of the page had its chance, including those that a CDN could not deliver. */
const pageLoaded = (): Promise<void> =>
  new Promise(resolve => {
    if (document.readyState === 'complete') resolve();
    else window.addEventListener('load', () => resolve(), { once: true });
  });

function load(url: string): Promise<void> {
  return new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = url;
    script.onload = () => resolve();
    script.onerror = () => reject(new Error(url));
    document.head.append(script);
  });
}

const formulaSource = (element: HTMLElement): string =>
  element.dataset.expression ?? element.textContent;

/** Shows the source, with an explanation, when KaTeX does not understand it. */
function renderFormula(element: HTMLElement): void {
  const source = formulaSource(element);
  try {
    libraries.katex!.render(
      source.replace(/^\s*(\$\$?)([\s\S]*)\1\s*$/, '$2').trim(),
      element,
      {
        displayMode: !element.classList.contains('notion-equation-inline'),
        strict: false, // Text in formulas may be Chinese.
      }
    );
    element.classList.remove('katex-error');
    element.removeAttribute('title');
    element.dataset.rendered = 'true';
  } catch {
    element.textContent = source;
    element.classList.add('katex-error');
    element.title = window.foldshipRender.formulaError;
    element.dataset.rendered = 'false';
  }
}

export async function renderFormulas(formulas: HTMLElement[]): Promise<void> {
  if (!libraries.katex) {
    await pageLoaded();
    if (!libraries.katex) await load(window.foldshipRender.katex);
  }
  formulas.forEach(renderFormula);

  await pageLoaded();
  const unknown = formulas.filter(
    element =>
      element.dataset.rendered === 'false' &&
      CHEMISTRY.test(formulaSource(element))
  );
  if (unknown.length) {
    await load(window.foldshipRender.mhchem);
    unknown.forEach(renderFormula);
  }
  const hidden = document.querySelector('.katex-mathml');
  if (hidden && getComputedStyle(hidden).position !== 'absolute') {
    const styles = document.createElement('link');
    styles.rel = 'stylesheet';
    styles.href = window.foldshipRender.styles;
    document.head.append(styles);
  }
}

/** Whether the text around an element is light, which means that the page is dark. */
function isDark(element: Element): boolean {
  const color = getComputedStyle(element.parentElement ?? element).color;
  const [r, g, b] = (color.match(/[\d.]+/g) ?? ['0', '0', '0']).map(Number);
  return 0.299 * r + 0.587 * g + 0.114 * b > 150;
}

function showError(element: HTMLElement, source: string, error: unknown): void {
  const title = document.createElement('strong');
  title.textContent = window.foldshipRender.diagramError;
  const message = document.createElement('small');
  message.textContent = error instanceof Error ? error.message : String(error);
  const code = document.createElement('code');
  code.textContent = source;
  element.replaceChildren(title, message, code);
}

export async function renderDiagrams(diagrams: HTMLElement[]): Promise<void> {
  for (const url of window.foldshipRender.mermaid) {
    if (!libraries.mermaid) await load(url).catch(() => undefined);
  }
  if (!libraries.mermaid) return; // The source stays readable.
  libraries.mermaid.initialize({
    startOnLoad: false,
    // Diagrams come from page content: no scripts, no event handlers.
    securityLevel: 'strict',
    suppressErrorRendering: true,
    theme: isDark(diagrams[0]) ? 'dark' : 'default',
    fontFamily: 'Arial, sans-serif',
    fontSize: 14,
    sequence: { wrap: true },
  });
  // One after another: Mermaid measures each diagram in the page.
  for (const [index, element] of diagrams.entries()) {
    const source = (element.dataset.originalCode ?? element.textContent).trim();
    let state = 'rendered';
    try {
      element.innerHTML = (
        await libraries.mermaid.render(`foldship-diagram-${index}`, source)
      ).svg;
    } catch (error) {
      showError(element, source, error);
      state = 'error';
    }
    element.classList.add(`mermaid-${state}`);
    element.dataset.rendered = String(state === 'rendered');
  }
}

export function start(): void {
  const find = (selector: string): HTMLElement[] => [
    ...document.querySelectorAll<HTMLElement>(selector),
  ];
  const formulas = find('.notion-equation');
  if (formulas.length) void renderFormulas(formulas);

  const diagrams = find('pre.mermaid');
  if (!diagrams.length) return;
  const observer = new IntersectionObserver(
    entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        observer.disconnect();
        void renderDiagrams(diagrams);
      }
    },
    { rootMargin: '100%' }
  );
  diagrams.forEach(diagram => observer.observe(diagram));
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', start);
} else {
  start();
}
