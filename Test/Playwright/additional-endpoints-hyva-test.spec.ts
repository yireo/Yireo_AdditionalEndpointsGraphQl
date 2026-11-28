import {test, HYVA_THEME} from './lib/additional-endpoints';
import {defineAdditionalEndpointsTests} from './lib/additional-endpoints-tests';

test.describe('Additional GraphQL endpoints (Hyva)', function () {
    defineAdditionalEndpointsTests(HYVA_THEME);
});
