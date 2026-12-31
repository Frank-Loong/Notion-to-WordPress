import { byId } from './dom';

/**
 * Lists people can extend, see Foldship\Admin\Form::repeater(). Calls `changed` after a row was removed.
 *
 * @returns Adds a row and returns it.
 */
export function initList(name: string, changed: () => void): () => HTMLElement {
  const list = byId(`foldship-${name}`);
  const template = byId<HTMLTemplateElement>(`foldship-${name}-template`);
  const button = byId(`foldship-${name}-add`);
  let next = Number(list.dataset.next);
  const add = () => {
    list.insertAdjacentHTML(
      'beforeend',
      template.innerHTML.replace(/__index__/g, String(next++))
    );
    return list.lastElementChild as HTMLElement;
  };
  button.addEventListener('click', () => {
    add().querySelector('input')!.focus();
    changed();
  });
  list.addEventListener('click', event => {
    const remove = (event.target as Element).closest('[data-remove]');
    if (!remove) return;
    remove.closest('[data-row]')!.remove();
    button.focus();
    changed();
  });
  return add;
}
