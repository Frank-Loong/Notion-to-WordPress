import type { NotionDatabase, NotionProperty } from '../shared/types/wordpress';
import { post, RequestError, t } from '../shared/utils/ajax';
import { all, byId, icon } from './dom';
import { matchOptions, matchProperty } from './properties';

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
  offer(
    'foldship-properties',
    properties.map(property => property.name)
  );
  const fields = all<HTMLInputElement>('[data-properties]');
  const statuses = all<HTMLInputElement>('[data-statuses]');

  /** Show what was found in the databases for an input, or `missing`. */
  const show = (input: HTMLInputElement, names: string[], missing = '') => {
    const match = input.parentElement!.querySelector('[data-match]')!;
    match.classList.toggle('is-matched', names.length > 0);
    match.replaceChildren(
      ...(names.length
        ? [icon('check'), [...new Set(names)].join('、')]
        : [missing])
    );
  };
  const showField = (input: HTMLInputElement) =>
    show(
      input,
      found
        .map(database => matchProperty(input.value, database.properties)?.name)
        .filter((name): name is string => name !== undefined),
      found.length ? t(input.value.trim() ? 'no_match' : 'not_synced') : ''
    );
  const showStatuses = () => {
    const names = byId<HTMLInputElement>('mapping_status').value;
    const used = found
      .map(database => matchProperty(names, database.properties))
      .filter((property): property is NotionProperty => property !== null);
    const options = used.flatMap(property => property.options);
    offer('foldship-statuses', options);
    statuses.forEach(input => {
      const matches = matchOptions(input.value, options);
      if (
        input.id === 'status_publish' &&
        used.some(property => property.type === 'checkbox')
      ) {
        matches.push(t('checked'));
      }
      show(input, matches, options.length ? t('no_match') : '');
    });
  };

  fields.forEach(input => {
    input.oninput = () => {
      showField(input);
      showStatuses();
    };
    showField(input);
  });
  statuses.forEach(input => (input.oninput = showStatuses));
  showStatuses();
}

/** Suggest values while typing. */
function offer(list: string, values: string[]): void {
  byId(list).replaceChildren(
    ...[...new Set(values)].map(value => new Option(value, value))
  );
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
