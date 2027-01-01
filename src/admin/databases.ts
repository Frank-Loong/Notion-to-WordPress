import type { NotionDatabase, NotionProperty } from '../shared/types/wordpress';
import { post, RequestError, t } from '../shared/utils/ajax';
import { all, byId, icon } from './dom';
import { matchOptions, matchProperty } from './properties';
import { findSources, showSources, sourceIcon, sourceLink } from './sources';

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

/** Pages have neither a type nor a status of their own, so they arrive as public pages. */
export function useDefaults(row: HTMLElement, database: NotionDatabase): void {
  if (database.type !== 'page') return;
  row.querySelector<HTMLSelectElement>('[name$="[post_type]"]')!.value = 'page';
  row.querySelector<HTMLSelectElement>('[name$="[post_status]"]')!.value =
    'publish';
}

/** Fields that are on or off. Other types of properties are ignored for them. */
const SWITCHES = ['mapping_sticky', 'mapping_comments'];
const isSwitch = (type: string) => type === 'checkbox' || type === 'formula';

const enteredKey = () => byId<HTMLInputElement>('notion_api_key').value.trim();

/** Suggest properties and values, and tell when a name does not exist in the database. */
function showProperties(row: HTMLElement, database: NotionDatabase): void {
  row
    .querySelectorAll<HTMLElement>('[data-database-filter], [data-own-names]')
    .forEach(box => (box.hidden = database.type === 'page'));
  if (database.type === 'page') return;
  offer(
    row.querySelector('datalist[id$="_properties"]')!.id,
    database.properties.map(({ name }) => name)
  );
  const say = (input: Element, box: string, missing: boolean) => {
    input.closest(box)!.querySelector('[data-match]')!.textContent = missing
      ? t('no_match')
      : '';
  };
  const update = () => {
    row.querySelectorAll<HTMLElement>('[data-filter]').forEach(filter => {
      const property = filter.querySelector<HTMLInputElement>(
        '[data-filter-property]'
      )!;
      const value = filter.querySelector<HTMLInputElement>(
        '[data-filter-value]'
      )!;
      const name = property.value.trim().toLowerCase();
      const match = database.properties.find(
        candidate => candidate.name.toLowerCase() === name
      );
      offer(value.getAttribute('list')!, match?.options ?? []);
      const unknown =
        !!match?.options.length &&
        value.value.trim() !== '' &&
        !matchOptions(value.value, match.options).length;
      say(property, '[data-filter]', name !== '' && (!match || unknown));
    });
    row
      .querySelectorAll<HTMLInputElement>('[data-own-name]')
      .forEach(input =>
        say(
          input,
          '.foldship-mapping',
          input.value.trim() !== '' &&
            !matchProperty(input.value, database.properties)
        )
      );
  };
  row.oninput = update;
  update();
}

/** Conditions can be added and removed, like the rows of initList(). */
function changeFilters(target: Element): void {
  const box = target.closest('[data-database-filter]');
  const list = box?.querySelector<HTMLElement>('[data-filters]');
  if (!box || !list) return;
  const add = target.closest<HTMLElement>('[data-add-filter]');
  const remove = target.closest('[data-remove-filter]');
  if (add) {
    const next = Number(list.dataset.next);
    list.dataset.next = String(next + 1);
    list.insertAdjacentHTML(
      'beforeend',
      box
        .querySelector('template')!
        .innerHTML.replace(/__filter__/g, String(next))
    );
    list.lastElementChild!.querySelector('input')!.focus();
  } else if (remove) {
    remove.closest('[data-filter]')!.remove();
    box.querySelector<HTMLElement>('[data-add-filter]')!.focus();
  } else {
    return;
  }
  list.dispatchEvent(new Event('input', { bubbles: true }));
}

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
    show(
      database.type === 'page'
        ? t('connected_page')
        : t('connected', database.properties.length),
      'ok'
    );
    row
      .querySelector('.foldship-tile')!
      .replaceChildren(sourceIcon(database.type));
    showProperties(row, database);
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
  const readable = (await Promise.all(databases.map(check))).filter(
    (database): database is NotionDatabase => database !== null
  );
  const found = readable.filter(database => database.type === 'database');
  status.hidden = found.length > 0;
  status.textContent = t(readable.length ? 'pages_only' : 'no_properties');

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
        ? [icon('check'), [...new Set(names)].join(', ')]
        : [missing])
    );
  };
  const empty = ({ id }: HTMLInputElement) =>
    id === 'address_property' ? 'off' : 'not_synced';
  const showField = (input: HTMLInputElement) =>
    show(
      input,
      found
        .map(database => matchProperty(input.value, database.properties))
        .filter((property): property is NotionProperty => property !== null)
        .filter(({ type }) => !SWITCHES.includes(input.id) || isSwitch(type))
        .map(({ name }) => name),
      found.length ? t(input.value.trim() ? 'no_match' : empty(input)) : ''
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

const idOf = (link: string) =>
  /[a-f0-9]{32}$/.exec(
    link
      .trim()
      .replace(/[?#].*$/, '')
      .replace(/-/g, '')
      .toLowerCase()
  )?.[0];

/** Offer what the key can read and is not in the list yet. */
async function offerMore(
  addDatabase: () => HTMLElement,
  again = false
): Promise<void> {
  const group = byId('foldship-more-sources');
  const key = enteredKey();
  if (!key && !window.foldship.state.key_hint) return;
  const sources = await findSources(key, again).catch(() => []);
  const used = new Set(inputs().map(input => idOf(input.value)));
  const others = sources.filter(source => !used.has(source.id));
  group.hidden = others.length === 0;
  showSources(
    group.querySelector<HTMLElement>('.foldship-sources')!,
    others,
    'plus',
    source => {
      const input =
        addDatabase().querySelector<HTMLInputElement>('[data-database]')!;
      input.value = sourceLink(source);
      input.dispatchEvent(new Event('change', { bubbles: true }));
      input.focus();
    }
  );
}

export function initDatabases(addDatabase: () => HTMLElement): void {
  const list = byId('foldship-databases');
  list.addEventListener('change', event => {
    const target = event.target as HTMLElement;
    const row = target.closest<HTMLElement>('[data-row]')!;
    const input = row.querySelector<HTMLInputElement>('[data-database]')!;
    void check(input).then(database => {
      if (database && target === input) useDefaults(row, database);
    });
    if (target === input) void offerMore(addDatabase);
  });
  list.addEventListener('click', event => {
    changeFilters(event.target as Element);
    // The row is gone once all listeners have run.
    if ((event.target as Element).closest('[data-remove]')) {
      window.setTimeout(() => void offerMore(addDatabase));
    }
  });
  byId('notion_api_key').addEventListener('change', () => {
    inputs().forEach(input => void check(input));
    void offerMore(addDatabase);
  });

  byId('foldship-app').addEventListener('foldship:tab', event => {
    const tab = (event as CustomEvent<string>).detail;
    if (tab === 'connection') {
      inputs().forEach(input => void check(input));
      // Something may have been shared in Notion meanwhile.
      void offerMore(addDatabase, true);
    }
    if (tab === 'mapping') void matchFields();
  });
}
