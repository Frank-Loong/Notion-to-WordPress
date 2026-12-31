import { beforeEach, describe, expect, test, vi } from 'vitest';
import { start } from './CodeBlocks';

const add = (html: string) => {
  document.body.innerHTML = html;
  return document.body.querySelector('code')!;
};
const block = (language: string, code: string) =>
  add(
    `<pre class="notion-block notion-code"><code class="language-${language}">${code}</code></pre>`
  );
const button = () => document.querySelector('button');

const writeText = vi.fn<(text: string) => Promise<void>>();

beforeEach(() => {
  writeText.mockReset().mockResolvedValue();
  vi.stubGlobal('navigator', { clipboard: { writeText } });
  window.foldshipCode = { copy: 'Copy', copied: 'Copied' };
});

describe('highlighting', () => {
  // The way Content_Converter writes the languages of Notion.
  test.each([
    ['typescript', 'const a = 1'],
    ['cpp', 'int a = 1;'],
    ['csharp', 'int a = 1;'],
    ['java/c/cpp/csharp', 'int a = 1;'],
    ['objective-c', 'int a = 1;'],
    ['html', '&lt;b&gt;'],
    ['xml', '&lt;b&gt;'],
    ['shell', 'echo "a"'],
    ['assembly', 'mov eax, 1 ; comment'],
    ['mathematica', '(* comment *)'],
  ])('%s', (language, source) => {
    const code = block(language, source);
    const text = code.textContent;
    start();
    expect(code.querySelector('.token')).not.toBeNull();
    expect(code.textContent).toBe(text);
  });

  test('markup in the code stays text', () => {
    const code = block('html', '&lt;img src=x onerror=alert(1)&gt;');
    start();
    expect(code.querySelector('img')).toBeNull();
    expect(code.textContent).toBe('<img src=x onerror=alert(1)>');
  });

  test('unknown languages stay plain', () => {
    const code = block('notion-formula', 'prop("a") &lt; 1');
    start();
    expect(code.innerHTML).toBe('prop("a") &lt; 1');
  });

  test('the work of another plugin is kept', () => {
    const code = block('css', '<i>a</i> { color: red }');
    start();
    expect(code.innerHTML).toBe('<i>a</i> { color: red }');
  });

  test('code from elsewhere is left alone', () => {
    const code = add('<pre><code class="language-css">a { }</code></pre>');
    start();
    expect(code.innerHTML).toBe('a { }');
    expect(button()).toBeNull();
  });
});

describe('copy button', () => {
  test('copies the code and says so', async () => {
    vi.useFakeTimers();
    block('css', 'a &gt; b { }');
    start();
    button()!.click();
    expect(writeText).toHaveBeenCalledWith('a > b { }');
    await vi.advanceTimersByTimeAsync(0);
    expect(button()!.textContent).toBe('Copied');
    await vi.advanceTimersByTimeAsync(2000);
    expect(button()!.textContent).toBe('Copy');
    vi.useRealTimers();
  });

  test('is missing where browsers do not allow it', () => {
    vi.stubGlobal('navigator', {});
    block('css', 'a { }');
    start();
    expect(button()).toBeNull();
  });
});
