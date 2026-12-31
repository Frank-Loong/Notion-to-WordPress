import type { NotionDatabase } from '../shared/types/wordpress';
import { post, RequestError, t } from '../shared/utils/ajax';
import { all, byId, icon } from './dom';
import { matchProperty } from './properties';

/** Databases already read, by what was entered for them. */
const known = new Map<string, NotionDatabase>();

const inputs = () =>
  all<HTMLInputElement>('#foldship-databases [data-database]');

export async function readDatabase(
  link: string,
  key: string
): Promise<NotionDatabase> {
  const cached = known.get(link + key);
  if (cached) return cached;
  const database = await post<NotionDatabase>('read_database', {
    database_id: link,
    api_key: key,
  });
  known.set(link + key, database);
  return database;
}

const enteredKey = () => byId<HTMLInputElement>('notion_api_key').value.trim();

/** Show whether the database of a row can be read, and use its name. */
async function check(input: HTMLInputElement): Promise<NotionDatabase | null> {
  const row = input.closest<HTMLElement>('[data-row]')!;
  const status = row.querySelector<HTMLElement>('[data-database-status]')!;
  const title = row.querySelector<HTMLElement>('[data-database-title]')!;
  const name = row.querySelector<HTMLInputElement>('[data-database-name]')!;
  const link = input.value.trim();
  const show = (text: string, result = '') => {
    status.textContent = text;
    row.dataset.result = result;
  };
  title.textContent = name.value || link || t('new_database');
  if (!link) {
    show('');
    return null;
  }
  show(t('checking'));
  try {
    const database = await readDatabase(link, enteredKey());
    if (input.value.trim() !== link) return null;
    show(t('connected', database.properties.length), 'ok');
    name.placeholder = database.title;
    title.textContent = name.value || database.title || link;
    input.removeAttribute('aria-invalid');
    return database;
  } catch (error) {
    show((error as Error).message, 'error');
    if (error instanceof RequestError && error.field === 'database') {
      input.setAttribute('aria-invalid', 'true');
    }
    return null;
  }
}

/** Show which property of the databases each field uses. */
async function matchFields(): Promise<void> {
  const status = byId('foldship-properties-status');
  const databases = inputs().filter(input => input.value.trim());
  if (!databases.length) return;
  status.hidden = false;
  status.textContent = t('reading');
  const found = (await Promise.all(databases.map(check))).filter(
    (database): database is NotionDatabase => database !== null
  );
  status.hidden = found.length > 0;
  status.textContent = t('no_properties');

  const properties = found.flatMap(database => database.properties);
  const names = [...new Set(properties.map(property => property.name))];
  byId('foldship-properties').replaceChildren(
    ...names.map(name => new Option(name, name))
  );
  const update = (input: HTMLInputElement) => {
    const match = input.parentElement!.querySelector('[data-match]')!;
    const matches = found
      .map(database => matchProperty(input.value, database.properties))
      .filter((name): name is string => name !== null);
    match.classList.toggle('is-matched', matches.length > 0);
    if (matches.length) {
      match.replaceChildren(icon('check'), [...new Set(matches)].join('、'));
    } else {
      match.replaceChildren(
        found.length ? t(input.value.trim() ? 'no_match' : 'not_synced') : ''
      );
    }
  };
  all<HTMLInputElement>('[data-mapping]').forEach(input => {
    input.oninput = () => update(input);
    update(input);
  });
}

export function initDatabases(): void {
  const list = byId('foldship-databases');
  list.addEventListener('change', event => {
    const row = (event.target as Element).closest('[data-row]');
    const input = row?.querySelector<HTMLInputElement>('[data-database]');
    if (input) void check(input);
  });
  byId('notion_api_key').addEventListener('change', () =>
    inputs().forEach(input => void check(input))
  );

  byId('foldship-app').addEventListener('foldship:tab', event => {
    const tab = (event as CustomEvent<string>).detail;
    if (tab === 'connection') inputs().forEach(input => void check(input));
    if (tab === 'mapping') void matchFields();
  });
}
