import type { NotionSource } from '../shared/types/wordpress';
import { post, t } from '../shared/utils/ajax';
import { icon } from './dom';

/** Databases and pages a key can read, by key. */
const found = new Map<string, Promise<NotionSource[]>>();

export function findSources(
  key: string,
  again = false
): Promise<NotionSource[]> {
  let sources = again ? undefined : found.get(key);
  if (!sources) {
    sources = post<NotionSource[]>('find_sources', { api_key: key }, 60000);
    found.set(key, sources);
    sources.catch(() => found.delete(key));
  }
  return sources;
}

export const sourceLink = (source: NotionSource): string =>
  `https://www.notion.so/${source.id}`;

export const sourceIcon = (type: NotionSource['type']): SVGSVGElement =>
  icon(type === 'page' ? 'document' : 'database');

/** Print a button for each source. `mark` is the icon at its end. */
export function showSources(
  list: HTMLElement,
  sources: NotionSource[],
  mark: string,
  choose: (source: NotionSource, button: HTMLButtonElement) => void
): void {
  list.replaceChildren(
    ...sources.map(source => {
      const button = document.createElement('button');
      const tile = document.createElement('span');
      const text = document.createElement('span');
      const title = document.createElement('span');
      const type = document.createElement('span');
      button.type = 'button';
      button.className = 'foldship-source';
      tile.className = source.icon ? 'foldship-emoji' : 'foldship-tile is-gray';
      tile.append(source.icon || sourceIcon(source.type));
      tile.setAttribute('aria-hidden', 'true');
      text.className = 'foldship-row-text';
      title.className = 'foldship-label';
      title.textContent = source.title || t('untitled');
      type.className = 'foldship-help';
      type.textContent = t(`source_${source.type}`);
      text.append(title, type);
      button.append(tile, text, icon(mark));
      button.addEventListener('click', () => choose(source, button));
      return button;
    })
  );
  list.hidden = sources.length === 0;
}
