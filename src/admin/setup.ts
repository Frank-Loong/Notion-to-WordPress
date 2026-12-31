import { RequestError } from '../shared/utils/ajax';
import { byId, onPress } from './dom';
import { readDatabase } from './databases';
import { save } from './settings';
import { startSync } from './sync';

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

  onPress('foldship-setup-start', async () => {
    const link = database.value.trim();
    try {
      await readDatabase(link, key.value.trim());
    } catch (error) {
      const wrongKey =
        error instanceof RequestError && error.field === 'notion_api_key';
      const input = wrongKey ? key : database;
      input.setAttribute('aria-invalid', 'true');
      input.focus();
      throw error;
    }
    byId<HTMLInputElement>('notion_api_key').value = key.value.trim();
    const row =
      document.querySelector('#foldship-databases [data-row]') ?? addDatabase();
    row.querySelector<HTMLInputElement>('[data-database]')!.value = link;
    await save();
    key.value = '';
    await startSync();
  });
}
