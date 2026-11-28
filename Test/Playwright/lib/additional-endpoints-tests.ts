import {
    test,
    expect,
    configure,
    openHomepage,
    graphql,
    expectError,
    createCustomerToken,
    getSigninTokenFromBrowserStorage,
    NOT_FOUND,
    TestData,
    blocks,
    pages,
    customer,
} from './additional-endpoints';

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineAdditionalEndpointsTests(theme: string) {
    let testData: TestData;

    test.beforeEach(async function ({page}) {
        testData = await configure(page, theme);
        await openHomepage(page);
    });

    test('loads an enabled product by ID and by SKU', async function ({page}) {
        const product = testData.products.enabled;

        const byId = await graphql(page, `{ productById(id: ${product.id}) { sku name } }`);
        expect(byId.data?.productById?.sku, JSON.stringify(byId)).toBe(product.sku);

        const bySku = await graphql(page, `{ productBySku(sku: "${product.sku}") { sku name } }`);
        expect(bySku.data?.productBySku?.sku, JSON.stringify(bySku)).toBe(product.sku);
    });

    test('hides disabled and invisible products', async function ({page}) {
        for (const product of [testData.products.disabled, testData.products.invisible]) {
            expectError(await graphql(page, `{ productById(id: ${product.id}) { sku } }`), NOT_FOUND.product);
            expectError(await graphql(page, `{ productBySku(sku: "${product.sku}") { sku } }`), NOT_FOUND.product);
        }
    });

    test('loads a category of the store, but not the tree root', async function ({page}) {
        const result = await graphql(page, `{ categoryById(id: ${testData.category_id}) { id name } }`);
        expect(result.data?.categoryById?.name, JSON.stringify(result)).toBe('Yireo AEG Category');

        expectError(await graphql(page, '{ categoryById(id: 1) { id name } }'), NOT_FOUND.category);
    });

    test('loads an active CMS block with processed content', async function ({page}) {
        const result = await graphql(page, `{ cmsBlock(identifier: "${blocks.active}") { identifier content } }`);
        const content: string = result.data?.cmsBlock?.content ?? '';
        expect(content, JSON.stringify(result)).toContain('Yireo AEG block');
        expect(content).toContain('foobar');
        expect(content).not.toContain('{{');
    });

    test('hides inactive and unknown CMS blocks without reflecting the input', async function ({page}) {
        expectError(
            await graphql(page, `{ cmsBlock(identifier: "${blocks.inactive}") { identifier } }`),
            NOT_FOUND.cmsBlock
        );

        const result = await graphql(page, '{ cmsBlock(identifier: "<img src=x onerror=alert(1)>") { identifier } }');
        expectError(result, NOT_FOUND.cmsBlock);
        expect(JSON.stringify(result)).not.toContain('onerror');
    });

    test('lists active CMS pages only', async function ({page}) {
        const result = await graphql(page, '{ cmsPages { items { identifier url_key title content } } }');
        const items: any[] = result.data?.cmsPages?.items ?? [];
        const identifiers = items.map(item => item.identifier);

        expect(identifiers, JSON.stringify(result)).toContain(pages.active);
        expect(identifiers).not.toContain(pages.inactive);

        const activePage = items.find(item => item.identifier === pages.active);
        expect(activePage.url_key).toBe(pages.active);
        expect(activePage.content).not.toContain('{{');
    });

    test('loads the CMS widget of the current theme with allowed parameters only', async function ({page}) {
        const result = await graphql(page, `{ cmsWidget(id: ${testData.widget_id}) {
            id title html parameters { name value }
        } }`);
        const widget = result.data?.cmsWidget;
        expect(widget, JSON.stringify(result)).toBeTruthy();
        expect(widget.title).toBe('Yireo AEG Widget');
        expect(widget.html).toContain('Yireo AEG block');

        const parameterNames = widget.parameters.map((parameter: any) => parameter.name);
        expect(parameterNames).toContain('block_id');
        expect(parameterNames).not.toContain('secret_parameter');
    });

    test('hides the CMS widget of another theme', async function ({page}) {
        expectError(
            await graphql(page, `{ cmsWidget(id: ${testData.other_theme_widget_id}) { id html } }`),
            NOT_FOUND.cmsWidget
        );
    });

    test('validates a customer token and rejects it after revoking', async function ({page}) {
        await configure(page, theme, {customer: {...customer}});

        const guest = await graphql(page, '{ validateCustomerToken }', {method: 'GET'});
        expect(guest.data?.validateCustomerToken, JSON.stringify(guest)).toBe(false);

        const customerToken = await createCustomerToken(page);
        const valid = await graphql(page, '{ validateCustomerToken }', {method: 'GET', token: customerToken});
        expect(valid.data?.validateCustomerToken, JSON.stringify(valid)).toBe(true);

        const revoke = await graphql(page, 'mutation { revokeCustomerToken { result } }', {token: customerToken});
        expect(revoke.data?.revokeCustomerToken?.result, JSON.stringify(revoke)).toBe(true);

        const revoked = await graphql(page, '{ validateCustomerToken }', {method: 'GET', token: customerToken});
        expect(revoked.data?.validateCustomerToken, JSON.stringify(revoked)).not.toBe(true);
    });

    test('validates the token of the logged-in customer from the browser storage', async function ({page}) {
        await configure(page, theme, {modules: ['Hyva_GraphqlTokens'], customer: {...customer, login: true}});
        await openHomepage(page);

        const signinToken = await getSigninTokenFromBrowserStorage(page);
        const result = await graphql(page, '{ validateCustomerToken }', {token: signinToken});
        expect(result.data?.validateCustomerToken, JSON.stringify(result)).toBe(true);
    });
}
