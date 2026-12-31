import '../styles/admin/admin.scss';
import { hasUnsavedChanges, initSettings } from './settings';
import { initSync } from './sync';
import { initTabs } from './tabs';

initTabs();
initSettings();
initSync(hasUnsavedChanges);
