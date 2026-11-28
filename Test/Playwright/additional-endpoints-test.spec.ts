import {test, LUMA_THEME} from './lib/additional-endpoints';
import {defineAdditionalEndpointsTests} from './lib/additional-endpoints-tests';

test.describe('Additional GraphQL endpoints (Luma)', function () {
    defineAdditionalEndpointsTests(LUMA_THEME);
});
