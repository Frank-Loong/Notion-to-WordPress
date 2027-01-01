import { initDatabases } from './databases';
import { hasUnsavedChanges, initSettings } from './settings';
import { initSetup } from './setup';
import { initSync } from './sync';
import { initTabs } from './tabs';
import { initUpdate } from './update';

const addDatabase = initSettings();
initDatabases(addDatabase);
initSetup(addDatabase);
initSync(hasUnsavedChanges);
initUpdate();
initTabs();
