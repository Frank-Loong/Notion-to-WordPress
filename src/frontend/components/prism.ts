/**
 * Prism with the languages that people paste into Notion most.
 *
 * scripts/assets.js gives this instance to the files of the languages, which expect a
 * global variable. Another Prism on the page stays as it is.
 */
import Prism from 'prismjs/components/prism-core.js';

// Do not touch code that is not from Notion.
Prism.manual = true;

export { Prism };
