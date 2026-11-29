import {
    test,
    expect,
    acquireLock,
    releaseLock,
    configure,
    defaultConfig,
    openConfigSection,
    saveConfigSection,
} from './lib/whoops';

const editorField = '#yireo_whoops_settings_editor';

test.describe('Whoops configuration', function () {
    test.describe.configure({mode: 'serial'});

    test.beforeEach(async function () {
        await acquireLock();
    });

    test.afterEach(async function ({page}) {
        try {
            await configure(page, {config: defaultConfig});
        } finally {
            releaseLock();
        }
    });

    test('lists the supported editors', async function ({page}) {
        await openConfigSection(page);

        const editor = page.locator(editorField);
        await expect(editor).toBeVisible();
        await expect(editor).toHaveValue('');
        for (const value of ['', 'phpstorm', 'vscode', 'cursor', 'xdebug']) {
            await expect(editor.locator(`option[value="${value}"]`)).toHaveCount(1);
        }

        await expect(page.getByText('Whoops is only used in the Developer Mode.')).toBeVisible();
    });

    test('saves the selected editor', async function ({page}) {
        await openConfigSection(page);
        const inherit = page.locator(editorField + '_inherit');
        if (await inherit.count() > 0 && await inherit.isChecked()) {
            await inherit.uncheck();
        }

        await page.locator(editorField).selectOption('vscode');
        await saveConfigSection(page);

        await expect(page.getByText('You saved the configuration.')).toBeVisible();
        await expect(page.locator(editorField)).toHaveValue('vscode');
    });
});
