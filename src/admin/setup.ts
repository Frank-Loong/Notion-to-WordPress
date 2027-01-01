import type { NotionSource } from '../shared/types/wordpress';
import { RequestError, t } from '../shared/utils/ajax';
import { all, byId, confirm, onPress } from './dom';
import { readDatabase, useDefaults } from './databases';
import { save } from './settings';
import { findSources, showSources, sourceLink } from './sources';
import { startSync } from './sync';

const isComplete = (key: string) => /^[\w-]{30,80}$/.test(key);

/** Offer what the key can read, as soon as it is complete. */
function initSources(key: HTMLInputElement, database: HTMLInputElement): void {
  const list = byId('foldship-setup-sources');
  const help = byId('foldship-setup-help');
  const refresh = byId('foldship-setup-refresh');
  const instructions = help.textContent;

  const mark = () =>
    all<HTMLElement>('#foldship-setup-sources .foldship-source').forEach(
      button =>
        button.setAttribute(
          'aria-pressed',
          String(button.dataset.link === database.value.trim())
        )
    );
  const choose = (source: NotionSource) => {
    database.value = sourceLink(source);
    database.removeAttribute('aria-invalid');
    mark();
  };
  const look = async (again = false) => {
    const entered = key.value.trim();
    const { key_hint: saved, configured } = window.notionToWp.state;
    if (configured || (entered ? !isComplete(entered) : !saved)) return;
    help.textContent = t('finding');
    refresh.hidden = true;
    try {
      const sources = await findSources(entered, again);
      if (key.value.trim() !== entered) return;
      showSources(list, sources, 'check', choose);
      all('#foldship-setup-sources .foldship-source').forEach(
        (button, index) => (button.dataset.link = sourceLink(sources[index]))
      );
      mark();
      help.textContent = sources.length ? instructions : t('nothing_shared');
      refresh.hidden = false;
    } catch (error) {
      if (key.value.trim() !== entered) return;
      list.hidden = true;
      help.textContent = (error as Error).message;
      refresh.hidden = false;
      if (error instanceof RequestError && error.field === 'notion_api_key') {
        key.setAttribute('aria-invalid', 'true');
      }
    }
  };

  key.addEventListener('input', () => void look());
  database.addEventListener('input', mark);
  onPress('foldship-setup-refresh', () => look(true));
  void look();
}

/** The first steps: check the key and the database, save both, and start. */
export function initSetup(addDatabase: () => HTMLElement): void {
  const key = byId<HTMLInputElement>('foldship-setup-key');
  const database = byId<HTMLInputElement>('foldship-setup-database');
  [key, database].forEach(input => {
    input.addEventListener('input', () =>
      input.removeAttribute('aria-invalid')
    );
    input.addEventListener('keydown', event => {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      if (input === key) database.focus();
      else byId('foldship-setup-start').click();
    });
  });
  initSources(key, database);

  onPress('foldship-setup-start', async () => {
    const link = database.value.trim();
    let found;
    try {
      found = await readDatabase(link, key.value.trim());
    } catch (error) {
      const wrongKey =
        error instanceof RequestError && error.field === 'notion_api_key';
      const input = wrongKey ? key : database;
      input.setAttribute('aria-invalid', 'true');
      input.focus();
      throw error;
    }
    if (found.type === 'page' && !(await confirm('page'))) return;
    byId<HTMLInputElement>('notion_api_key').value = key.value.trim();
    const row =
      document.querySelector<HTMLElement>('#foldship-databases [data-row]') ??
      addDatabase();
    row.querySelector<HTMLInputElement>('[data-database]')!.value = link;
    useDefaults(row, found);
    await save();
    key.value = '';
    await startSync();
  });
}
