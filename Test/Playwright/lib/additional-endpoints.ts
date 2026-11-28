import {test, expect, Page} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const NOT_FOUND = {
    product: 'The requested product was not found',
    category: 'The requested category was not found',
    cmsBlock: 'The requested CMS block was not found',
    cmsWidget: 'The requested CMS widget was not found',
};

export const blocks = {active: 'yireo-aeg-active-block', inactive: 'yireo-aeg-inactive-block'};
export const pages = {active: 'yireo-aeg-active-page', inactive: 'yireo-aeg-inactive-page'};

export const customer = {
    email: 'yireo-aeg-customer@example.com',
    password: 'Yireo-AEG-Password123!',
};

type ProductData = {id: number; sku: string};

export type TestData = {
    products: {enabled: ProductData; disabled: ProductData; invisible: ProductData};
    category_id: number;
    widget_id: number;
    other_theme_widget_id: number;
};

export type GraphQlResult = {data?: Record<string, any>; errors?: {message: string}[]};

type GraphQlOptions = {method?: 'GET' | 'POST'; token?: string};

const token = () => process.env.TEST_TOKEN;

/**
 * Configure the theme and create the test data via the Loki_FunctionalTests configure endpoint
 *
 * The endpoint resets the theme to Magento/luma when `theme` is missing, so the theme is passed with every call.
 */
export async function configure(page: Page, theme: string, payload: Record<string, any> = {}): Promise<TestData> {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({theme, config: {}, additional_endpoints_graphql: true, ...payload}),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    const missingModules = String(data.error ?? '').startsWith('Modules not active');
    test.skip(missingModules, String(data.error));
    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);

    const testData = data.result?.additional_endpoints_graphql;
    expect(testData, 'Test data (is Yireo_AdditionalEndpointsGraphQlTestFixture enabled?)').toBeTruthy();
    expect(testData.errors ?? [], 'Test data errors').toEqual([]);

    return testData as TestData;
}

export async function openHomepage(page: Page) {
    const response = await page.goto('/', {waitUntil: 'load'});
    expect(response, 'Homepage response').not.toBeNull();
    expect(response!.status()).toBe(200);
}

/**
 * Send a GraphQL query from within the page, like a storefront component would do
 */
export async function graphql(page: Page, query: string, options: GraphQlOptions = {}): Promise<GraphQlResult> {
    return page.evaluate(async ({query, method, token}) => {
        const headers: Record<string, string> = {'Content-Type': 'application/json', 'Store': 'default'};
        if (token) {
            headers['Authorization'] = 'Bearer ' + token;
        }

        const url = method === 'GET' ? '/graphql?query=' + encodeURIComponent(query) : '/graphql';
        const response = await fetch(url, {
            method,
            headers,
            credentials: 'omit',
            body: method === 'GET' ? undefined : JSON.stringify({query}),
        });

        return response.json();
    }, {query, method: options.method ?? 'POST', token: options.token ?? ''});
}

export function expectError(result: GraphQlResult, message: string) {
    expect(result.errors?.[0]?.message, JSON.stringify(result)).toBe(message);
}

export async function createCustomerToken(page: Page): Promise<string> {
    const result = await graphql(page, `mutation { generateCustomerToken(
        email: "${customer.email}", password: "${customer.password}"
    ) { token } }`);

    const customerToken = result.data?.generateCustomerToken?.token;
    expect(customerToken, JSON.stringify(result)).toBeTruthy();

    return customerToken;
}

/**
 * Read the token that Hyva_GraphqlTokens adds to the customer section data
 *
 * Hyva loads the section data on every page load, while Luma only reloads it when it is invalidated by a frontend
 * action. Because the customer is logged in via the configure endpoint, Luma is asked to reload the section here.
 */
export async function getSigninTokenFromBrowserStorage(page: Page): Promise<string> {
    await page.evaluate(() => new Promise<void>(resolve => {
        const requireJs = (window as any).require;
        if (typeof requireJs !== 'function') {
            resolve();
            return;
        }

        requireJs(['Magento_Customer/js/customer-data'], (customerData: any) => {
            customerData.reload(['customer'], true).always(() => resolve());
        }, () => resolve());
    }));

    let signinToken = '';
    await expect.poll(async () => {
        signinToken = await page.evaluate(() => {
            const storage = JSON.parse(window.localStorage.getItem('mage-cache-storage') || '{}');
            return storage.customer?.signin_token ?? '';
        });

        return signinToken;
    }, {message: 'signin_token in mage-cache-storage (is Hyva_GraphqlTokens enabled?)', timeout: 20000}).not.toBe('');

    return signinToken;
}

export {test, expect};
