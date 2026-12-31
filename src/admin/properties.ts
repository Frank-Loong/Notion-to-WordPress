import type { NotionProperty } from '../shared/types/wordpress';

const split = (names: string) =>
  names
    .split(',')
    .map(name => name.trim())
    .filter(Boolean);

/**
 * The property a field uses: the first of the entered names that exists.
 * Works like Foldship\Services\Property_Formatter::find().
 */
export function matchProperty(
  names: string,
  properties: NotionProperty[]
): NotionProperty | null {
  for (const name of split(names)) {
    const match =
      properties.find(property => property.name === name) ??
      properties.find(
        property => property.name.toLowerCase() === name.toLowerCase()
      );
    if (match) return match;
  }
  return null;
}

/** The options of a property that are among the entered names. */
export function matchOptions(names: string, options: string[]): string[] {
  const entered = split(names.toLowerCase().replaceAll('，', ','));
  return options.filter(option => entered.includes(option.toLowerCase()));
}
