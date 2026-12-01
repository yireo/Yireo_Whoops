import {
    test,
    expect,
    acquireLock,
    releaseLock,
    configure,
    configureWhoops,
    defaultConfig,
    getMode,
    expectNoWhoopsPage,
    exceptionPath,
    errorPath,
    jsonHeaders,
} from './whoops';

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineWhoopsTests(theme: string) {
    test.describe.configure({mode: 'serial'});

    let mode: string;

    test.beforeEach(async function ({page}) {
        await acquireLock();
        await configureWhoops(page, theme);
        mode = await getMode(page.request);
    });

    test.afterEach(async function ({page}) {
        try {
            await configure(page, {theme, config: defaultConfig});
        } finally {
            releaseLock();
        }
    });

    test('renders the homepage without a Whoops page', async function ({page}) {
        const response = await page.goto('/');
        expect(response?.status(), 'Homepage response status').toBe(200);
        await expect(page.locator('.Whoops')).toHaveCount(0);
    });

    test('shows the Whoops page for an exception in developer mode only', async function ({page}) {
        const response = await page.goto(exceptionPath);
        expect(response?.status()).toBeGreaterThanOrEqual(500);

        if (mode !== 'developer') {
            await expectNoWhoopsPage(page, 'Whoops fixture exception');
            return;
        }

        await expect(page.locator('.Whoops .exception')).toBeVisible();
        await expect(page.locator('.exc-title')).toContainText('RuntimeException');
        await expect(page.locator('.exc-message')).toContainText('Whoops fixture exception');
    });

    test('shows the original PHP error in developer mode only', async function ({page}) {
        const response = await page.goto(errorPath);
        expect(response?.status()).toBeGreaterThanOrEqual(500);

        if (mode !== 'developer') {
            await expectNoWhoopsPage(page, 'Whoops fixture error');
            return;
        }

        await expect(page.locator('.Whoops .exception')).toBeVisible();
        await expect(page.locator('.exc-title-primary')).toHaveText('Error');
        await expect(page.locator('.exc-message')).toContainText('Whoops fixture error');
    });

    test('returns JSON for AJAX requests in developer mode only', async function ({page}) {
        const response = await page.request.get(exceptionPath, {headers: jsonHeaders});
        expect(response.status()).toBeGreaterThanOrEqual(500);
        const body = await response.text();

        if (mode !== 'developer') {
            expect(body).not.toContain('Whoops fixture exception');
            return;
        }

        expect(response.headers()['content-type']).toContain('application/json');
        const data = JSON.parse(body);
        expect(data.error.type).toBe('RuntimeException');
        expect(data.error.message).toBe('Whoops fixture exception');
        expect(Array.isArray(data.error.trace)).toBeTruthy();
        for (const frame of data.error.trace) {
            expect(frame).not.toHaveProperty('args');
        }
    });

    test('returns JSON for an AJAX call from a storefront page in developer mode only', async function ({page}) {
        await page.goto('/');
        const result = await page.evaluate(async function (path) {
            const response = await fetch(path, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
            return {status: response.status, contentType: response.headers.get('content-type') ?? '', body: await response.text()};
        }, exceptionPath);

        expect(result.status).toBeGreaterThanOrEqual(500);

        if (mode !== 'developer') {
            expect(result.body).not.toContain('Whoops fixture exception');
            return;
        }

        expect(result.contentType).toContain('application/json');
        expect(JSON.parse(result.body).error.message).toBe('Whoops fixture exception');
    });

    test('hides cookies and credentials on the Whoops page in developer mode', async function ({page, context}) {
        test.skip(mode !== 'developer', 'Whoops is only used in developer mode');

        const baseUrl = new URL(test.info().project.use.baseURL as string);
        await context.addCookies([{name: 'PHPSESSID', value: 'whoopssecretsession', url: baseUrl.origin}]);
        await page.setExtraHTTPHeaders({'Authorization': 'Bearer whoopssecrettoken'});
        await page.goto(exceptionPath);

        await expect(page.locator('.Whoops .exception')).toBeVisible();
        const content = await page.content();
        expect(content).not.toContain('whoopssecrettoken');

        const contentWithoutSession = await page.evaluate(function () {
            const root = document.documentElement.cloneNode(true) as HTMLElement;
            root.querySelector('#sg-session')?.remove();
            return root.outerHTML;
        });
        expect(contentWithoutSession).not.toContain('whoopssecretsession');
    });

    test('uses the module templates without frame arguments in developer mode', async function ({page}) {
        test.skip(mode !== 'developer', 'Whoops is only used in developer mode');

        await page.goto(exceptionPath);

        await expect(page.locator('.Whoops .exception')).toBeVisible();
        await expect(page.locator('[id^="frame-code-args-"]')).toHaveCount(0);
        await expect(page.locator('.search-for-help a[href*="magento.stackexchange.com"]')).toHaveCount(1);
    });

    test('links stack frames to the configured editor in developer mode', async function ({page}) {
        test.skip(mode !== 'developer', 'Whoops is only used in developer mode');

        await configureWhoops(page, theme, {'yireo_whoops/settings/editor': 'vscode'});
        await page.goto(exceptionPath);

        const editorLink = page.locator('.editor-link').first();
        await expect(editorLink).toHaveAttribute('href', /^vscode:\/\/file\//);
    });

    test('shows no Whoops page to a client outside the allowed IPs', async function ({page}) {
        await configureWhoops(page, theme, {'dev/restrict/allow_ips': '192.0.2.1'});

        const response = await page.goto(exceptionPath);
        expect(response?.status()).toBeGreaterThanOrEqual(500);
        await expect(page.locator('.Whoops')).toHaveCount(0);
    });
}
