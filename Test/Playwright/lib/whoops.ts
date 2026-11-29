import {test, expect, APIRequestContext, Page} from '@playwright/test';
import {mkdirSync, rmSync, statSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const exceptionPath = '/whoops_test/index/exception';
export const errorPath = '/whoops_test/index/error';
export const jsonHeaders = {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'};

export const defaultConfig = {
    'yireo_whoops/settings/editor': '',
    'dev/restrict/allow_ips': '',
};

export type AdminUser = {
    username: string,
    password: string,
    email: string,
    firstname: string,
    lastname: string,
    resources: string[],
};

export const ADMIN_USER: AdminUser = {
    username: 'whoops_admin',
    password: process.env.WHOOPS_ADMIN_PASSWORD || 'Wh00ps-Test-123!',
    email: 'whoops_admin@example.com',
    firstname: 'Whoops',
    lastname: 'Test',
    resources: [
        'Magento_Backend::admin',
        'Magento_Backend::stores',
        'Magento_Backend::stores_settings',
        'Magento_Config::config',
        'Yireo_Whoops::config',
    ],
};

export const adminPath = (): string => (process.env.ADMIN_PATH ?? '').trim().replace(/^\/+|\/+$/g, '') || 'admin';

const lockDir = join(tmpdir(), 'yireo-whoops-playwright.lock');
const staleLockMs = 5 * 60 * 1000;

/**
 * The Whoops settings are global store configuration, so tests running in different workers must never overlap
 */
export async function acquireLock(): Promise<void> {
    const deadline = Date.now() + 120000;
    while (true) {
        try {
            mkdirSync(lockDir);
            return;
        } catch (error: any) {
            if (error.code !== 'EEXIST') {
                throw error;
            }
        }

        try {
            if (Date.now() - statSync(lockDir).mtimeMs > staleLockMs) {
                rmSync(lockDir, {recursive: true, force: true});
                continue;
            }
        } catch (error) {
            continue;
        }

        if (Date.now() > deadline) {
            throw new Error(`Could not acquire lock ${lockDir}`);
        }

        await new Promise(resolve => setTimeout(resolve, 250));
    }
}

export function releaseLock(): void {
    rmSync(lockDir, {recursive: true, force: true});
}

export async function configure(page: Page, payload: Record<string, any>) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + encodeURIComponent(process.env.TEST_TOKEN ?? ''), {
        form: {config: JSON.stringify(payload)},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    expect(data.error, 'Configure error').toBeFalsy();
    return data.result ?? {};
}

/**
 * Configure the theme and the Whoops settings; the configure endpoint resets the theme to Magento/luma when `theme` is missing
 */
export async function configureWhoops(page: Page, theme: string, config: Record<string, string> = {}) {
    const result = await configure(page, {theme, config: {...defaultConfig, ...config}});

    const themeErrors: string[] = result.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
}

export async function getMode(request: APIRequestContext): Promise<string> {
    const response = await request.get('/whoops_test/index/mode');
    expect(response.ok(), 'Fixture module Yireo_WhoopsTestFixture is installed').toBeTruthy();
    return (await response.json()).mode;
}

export async function expectNoWhoopsPage(page: Page, message: string) {
    await expect(page.locator('.Whoops')).toHaveCount(0);
    expect(await page.content()).not.toContain(message);
}

export async function loginAsAdmin(page: Page, user: AdminUser = ADMIN_USER) {
    await page.goto('/' + adminPath() + '/');

    const usernameField = page.locator('#username');
    if (await usernameField.count() === 0) {
        return;
    }

    await usernameField.fill(user.username);
    await page.locator('#login').fill(user.password);
    await page.locator('.action-login').click();
    await expect(page.locator('#username'), 'Admin login failed').toHaveCount(0);
}

export async function openConfigSection(page: Page, user: AdminUser = ADMIN_USER) {
    await configure(page, {adminUser: user, config: {...defaultConfig, 'admin/security/use_form_key': 0}});
    await loginAsAdmin(page, user);
    await page.goto(`/${adminPath()}/admin/system_config/edit/section/yireo_whoops/`);
}

export async function saveConfigSection(page: Page) {
    await Promise.all([
        page.waitForResponse(response => response.url().includes('/system_config/save')),
        page.locator('#save').click(),
    ]);
}
