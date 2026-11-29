import {test, HYVA_THEME} from './lib/whoops';
import {defineWhoopsTests} from './lib/whoops-tests';

test.describe('Whoops (Hyva)', function () {
    defineWhoopsTests(HYVA_THEME);
});
