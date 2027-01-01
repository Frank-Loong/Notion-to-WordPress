import type { PluginUpdate } from '../shared/types/wordpress';
import { post, t } from '../shared/utils/ajax';
import { byId, onPress } from './dom';

function show({ version, url }: PluginUpdate): void {
  byId('foldship-update-status').textContent = version
    ? t('update_found', version)
    : t('update_none');
  const link = byId<HTMLAnchorElement>('foldship-update');
  link.hidden = !url;
  link.href = url;
  byId('foldship-check-update').hidden = Boolean(url);
}

/** WordPress looks for updates by itself. This is for people who do not want to wait. */
export function initUpdate(): void {
  const { update } = window.foldship;
  // WordPress.org delivers the updates of its own edition.
  if (!update) return;
  if (update.version) show(update);
  onPress('foldship-check-update', async () =>
    show(await post<PluginUpdate>('check_update'))
  );
}
