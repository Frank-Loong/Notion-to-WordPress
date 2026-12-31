import '../styles/admin/admin.scss';
import { initDatabases } from './databases';
import { hasUnsavedChanges, initSettings } from './settings';
import { initSetup } from './setup';
import { initSync } from './sync';
import { initTabs } from './tabs';

const addDatabase = initSettings();
initDatabases();
initSetup(addDatabase);
initSync(hasUnsavedChanges);
initTabs();
