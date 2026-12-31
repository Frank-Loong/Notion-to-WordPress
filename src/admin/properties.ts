import type { NotionProperty } from '../shared/types/wordpress';

/**
 * Name of the property a field uses: the first of the entered names that exists.
 * Works like Foldship\Services\Property_Formatter::find().
 */
export function matchProperty(
  names: string,
  properties: NotionProperty[]
): string | null {
  for (const name of names.split(',').map(part => part.trim())) {
    if (!name) continue;
    const match =
      properties.find(property => property.name === name) ??
      properties.find(
        property => property.name.toLowerCase() === name.toLowerCase()
      );
    if (match) return match.name;
  }
  return null;
}
