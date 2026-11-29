import {test, LUMA_THEME} from './lib/whoops';
import {defineWhoopsTests} from './lib/whoops-tests';

test.describe('Whoops (Luma)', function () {
    defineWhoopsTests(LUMA_THEME);
});
