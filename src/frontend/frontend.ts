import '../styles/frontend/frontend.scss';

const HEADER_SELECTORS = [
  'header[style*="position: fixed"]',
  '.fixed-header',
  '.sticky-header',
  '#masthead',
  '.site-header',
];

function computeHeaderOffset(): number {
  let maxHeight = 0;
  HEADER_SELECTORS.forEach(selector => {
    const el = document.querySelector<HTMLElement>(selector);
    if (!el) return;
    const pos = window.getComputedStyle(el).position;
    if (pos === 'fixed' || pos === 'sticky') {
      maxHeight = Math.max(maxHeight, el.offsetHeight);
    }
  });
  return maxHeight + 20;
}

function updateHeaderOffset(): number {
  const offset = computeHeaderOffset();
  document.documentElement.style.setProperty(
    '--ntw-header-offset',
    `${offset}px`
  );
  return offset;
}

function highlightBlock(el: HTMLElement): void {
  el.classList.remove('notion-block-highlight');
  void el.getBoundingClientRect();
  el.classList.add('notion-block-highlight');
  const clear = () => el.classList.remove('notion-block-highlight');
  el.addEventListener('animationend', clear, { once: true });
  setTimeout(clear, 2000);
}

function scrollToNotionBlock(hash: string): boolean {
  if (!hash.startsWith('#notion-block-')) return false;
  const target = document.getElementById(hash.slice(1));
  if (!target) return false;

  const smooth = 'scrollBehavior' in document.documentElement.style;
  const headerOffset = updateHeaderOffset();
  target.scrollIntoView({
    block: 'center',
    behavior: smooth ? 'smooth' : 'auto',
  });

  setTimeout(
    () => {
      const top = target.getBoundingClientRect().top;
      if (top < headerOffset) {
        const delta = top - headerOffset;
        if (smooth) {
          window.scrollBy({ top: delta, behavior: 'smooth' });
        } else {
          window.scrollBy(0, delta);
        }
      }
    },
    smooth ? 100 : 0
  );

  highlightBlock(target);
  try {
    window.history.replaceState(null, '', hash);
  } catch {
    // ignore history errors in sandboxed frames
  }
  return true;
}

function initLazyImages(): void {
  const images = document.querySelectorAll<HTMLImageElement>('img[data-src]');
  if (images.length === 0) return;

  if (!('IntersectionObserver' in window)) {
    images.forEach(img => {
      const src = img.getAttribute('data-src');
      if (src) {
        img.src = src;
        img.removeAttribute('data-src');
      }
    });
    return;
  }

  const observer = new IntersectionObserver(entries => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      const img = entry.target as HTMLImageElement;
      const src = img.getAttribute('data-src');
      if (src) {
        img.src = src;
        img.removeAttribute('data-src');
      }
      observer.unobserve(img);
    });
  });

  images.forEach(img => observer.observe(img));
}

function initFrontend(): void {
  updateHeaderOffset();
  initLazyImages();

  document.addEventListener('click', event => {
    const link = (event.target as Element | null)?.closest(
      'a[href^="#notion-block-"]'
    );
    if (!link) return;
    const href = link.getAttribute('href');
    if (href && scrollToNotionBlock(href)) {
      event.preventDefault();
    }
  });

  window.addEventListener('hashchange', () => {
    if (window.location.hash.startsWith('#notion-block-')) {
      scrollToNotionBlock(window.location.hash);
    }
  });

  window.addEventListener('resize', updateHeaderOffset);

  if (window.location.hash.startsWith('#notion-block-')) {
    setTimeout(() => scrollToNotionBlock(window.location.hash), 300);
  }
}

window.NotionWpFrontend = { init: initFrontend };

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initFrontend);
} else {
  initFrontend();
}
