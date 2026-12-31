/** Highlights source code, and adds a button that copies it. */
import { Prism } from './prism';
import './languages';

/** Prism's name for a language, where Notion has another one. */
const NAMES: Record<string, string> = {
  assembly: 'nasm',
  flow: 'javascript',
  'java/c/cpp/csharp': 'java',
  'llvm-ir': 'llvm',
  'objective-c': 'objectivec',
};

export function highlight(code: HTMLElement): void {
  const name = /(?:^| )language-(\S+)/.exec(code.className)?.[1] ?? '';
  const language = NAMES[name] ?? name;
  // Elements inside mean that a plugin of the site was here first.
  if (Prism.languages[language] && !code.childElementCount) {
    code.innerHTML = Prism.highlight(
      code.textContent,
      Prism.languages[language],
      language
    );
  }
}

/** The button stays in its corner while long lines scroll, so it cannot be inside the block. */
export function addCopyButton(block: HTMLElement): void {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'notion-code-copy';
  button.textContent = window.foldshipCode.copy;
  button.addEventListener('click', () => {
    void navigator.clipboard.writeText(block.textContent).then(() => {
      button.textContent = window.foldshipCode.copied;
      setTimeout(() => (button.textContent = window.foldshipCode.copy), 2000);
    });
  });
  const frame = document.createElement('div');
  frame.className = 'notion-code-frame';
  block.replaceWith(frame);
  frame.append(block, button);
}

export function start(): void {
  document
    .querySelectorAll<HTMLElement>('.notion-code > code')
    .forEach(code => {
      const block = code.parentElement!;
      highlight(code);
      // Long lines scroll with the arrow keys, too.
      if (block.scrollWidth > block.clientWidth) block.tabIndex = 0;
      // Browsers offer the clipboard only to sites with HTTPS.
      if (navigator.clipboard) addCopyButton(block);
    });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', start);
} else {
  start();
}
