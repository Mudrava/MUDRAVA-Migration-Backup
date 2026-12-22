import { test, expect } from '@playwright/test';
import * as path from 'node:path';
import * as fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const SOURCE = process.env.SOURCE_URL || 'http://localhost:8081';
const PASS = process.env.SOURCE_ADMIN_PASSWORD || 'test-only-password';

async function login(page: import('@playwright/test').Page): Promise<void> {
    await page.goto(SOURCE + '/wp-login.php');
    await page.fill('#user_login', 'admin');
    await page.fill('#user_pass', PASS);
    await page.click('#wp-submit');
    await page.waitForURL(/wp-admin/);
}

test('unknown restore point state requires explicit acknowledgement', async ({ page }) => {
    await page.route('**/wp-json/mudrava/v1/restore-point*', async (route) => {
        await route.fulfill({
            status: 500,
            contentType: 'application/json',
            body: JSON.stringify({ code: 'MUDRAVA_TEST_UNKNOWN' }),
        });
    });
    await login(page);
    await page.goto(SOURCE + '/wp-admin/admin.php?page=mudrava');
    await expect(page.locator('#mudrava-restore-point')).toContainText('MUDRAVA_TEST_UNKNOWN');

    await page.click('.mudrava-tab[data-tab="restore"]');
    const archive = test.info().outputPath('archive.mudrava');
    fs.copyFileSync(path.resolve(__dirname, '../GoldenArchives/golden_v1.golden'), archive);
    await page.setInputFiles('#mudrava-file', archive);
    await expect(page.locator('#mudrava-unsafe-row')).toBeVisible();
    await expect(page.locator('#mudrava-start-restore')).toBeDisabled();
    await page.check('#mudrava-proceed-unsafe');
    await expect(page.locator('#mudrava-start-restore')).toBeEnabled();
});

test('archive pager navigates real archive cards', async ({ page }) => {
    const setup = `set -e
      dir=$(find /var/www /tmp -maxdepth 1 -type d -name 'mudrava-backups-*' | head -n 1)
      if [ -z "$dir" ]; then exit 1; fi
      cp /var/www/html/wp-content/plugins/mudrava-migration-backup/tests/GoldenArchives/golden_v1.golden "$dir/pager-base.mudrava"
      for i in 1 2 3 4 5 6; do cp "$dir/pager-base.mudrava" "$dir/pager-$i.mudrava"; done`;
    execFileSync('docker', ['compose', 'exec', '-T', 'source', 'bash', '-c', setup]);
    try {
        await login(page);
        await page.goto(SOURCE + '/wp-admin/admin.php?page=mudrava');
        await page.click('.mudrava-tab[data-tab="archives"]');
        await expect(page.locator('#mudrava-archive-list .mudrava-arc')).toHaveCount(5);
        const firstBefore = await page.locator('#mudrava-archive-list .mudrava-arc-name').first().textContent();
        const pageTwo = page.getByRole('button', { name: 'Page 2', exact: true });
        await pageTwo.click();
        await expect(pageTwo).toHaveAttribute('aria-current', 'page');
        expect(await page.locator('#mudrava-archive-list .mudrava-arc').count()).toBeGreaterThan(0);
        const firstAfter = await page.locator('#mudrava-archive-list .mudrava-arc-name').first().textContent();
        expect(firstAfter).not.toBe(firstBefore);
        await page.getByRole('button', { name: 'Previous page', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Page 1', exact: true })).toHaveAttribute('aria-current', 'page');
    } finally {
        execFileSync('docker', ['compose', 'exec', '-T', 'source', 'bash', '-c', "rm -f /var/www/mudrava-backups-*/pager-*.mudrava /tmp/mudrava-backups-*/pager-*.mudrava"]);
    }
});

test('content picker loads and updates exclusion summary', async ({ page }) => {
    await login(page);
    await page.goto(SOURCE + '/wp-admin/admin.php?page=mudrava');
    await page.click('#mudrava-content-toggle');
    const rows = page.locator('#mudrava-files-list .mudrava-prow');
    await rows.first().waitFor({ state: 'visible', timeout: 30_000 });
    expect(await rows.count()).toBeGreaterThan(0);
    await page.uncheck('#mudrava-files-all');
    await expect(page.locator('#mudrava-content-summary')).toContainText('Excluded');
    await page.check('#mudrava-files-all');
    await expect(page.locator('#mudrava-content-summary')).toContainText('Everything included');
});

test('maintenance confirmation can be cancelled', async ({ page }) => {
    await login(page);
    await page.goto(SOURCE + '/wp-admin/admin.php?page=mudrava');
    await page.click('.mudrava-tab[data-tab="maintenance"]');
    const checkbox = page.locator('#mudrava-maint-auto_drafts');
    await expect(checkbox).toBeEnabled();
    await checkbox.check();
    let dialogSeen = false;
    page.on('dialog', async (dialog) => {
        dialogSeen = true;
        await dialog.dismiss();
    });
    await page.click('#mudrava-maint-apply');
    await expect.poll(() => dialogSeen).toBe(true);
    await expect(page.locator('#mudrava-maint-status')).not.toContainText('Cleaned');
});

test('archive restore uses stored archive without upload', async ({ page }) => {
    const setup = `set -e
      dir=$(find /var/www /tmp -maxdepth 1 -type d -name 'mudrava-backups-*' | head -n 1)
      if [ -z "$dir" ]; then exit 1; fi
      cp /var/www/html/wp-content/plugins/mudrava-migration-backup/tests/GoldenArchives/golden_v1.golden "$dir/direct-restore-ui.mudrava"`;
    execFileSync('docker', ['compose', 'exec', '-T', 'source', 'bash', '-c', setup]);
    let importBody = '';
    let uploadRequests = 0;
    page.on('request', (request) => {
        if (request.url().includes('/upload/')) { uploadRequests++; }
    });
    await page.route('**/restore-point*', async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({ safe: false }),
        });
    });
    await page.route('**/archive-info*', async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({}),
        });
    });
    await page.route('**/job/import', async (route) => {
        importBody = route.request().postData() || '';
        await route.fulfill({
            status: 409,
            contentType: 'application/json',
            body: JSON.stringify({ code: 'MUDRAVA_TEST_STOP', message: 'Request captured' }),
        });
    });
    try {
        await login(page);
        await page.goto(SOURCE + '/wp-admin/admin.php?page=mudrava');
        await page.click('.mudrava-tab[data-tab="archives"]');
        const restore = page.locator('.mudrava-restore-archive[data-archive-id="direct-restore-ui"]');
        await expect(restore).toBeVisible();
        await restore.click();
        await expect(page.locator('#mudrava-panel-restore')).toBeVisible();
        await expect(page.locator('#mudrava-existing-archive')).toContainText('direct-restore-ui');
        await page.check('#mudrava-proceed-unsafe');
        await expect(page.locator('#mudrava-start-restore')).toBeEnabled();
        page.on('dialog', (dialog) => dialog.accept());
        await page.click('#mudrava-start-restore');
        await expect.poll(() => importBody).not.toBe('');
        const payload = JSON.parse(importBody);
        expect(payload.archive_id).toBe('direct-restore-ui');
        expect(payload.expected_parts).toBe(1);
        expect(payload.proceed_unsafe).toBe(true);
        expect(payload.restore_point_archive_id).toBe('');
        expect(uploadRequests).toBe(0);
    } finally {
        execFileSync('docker', ['compose', 'exec', '-T', 'source', 'bash', '-c', "rm -f /var/www/mudrava-backups-*/direct-restore-ui.mudrava /tmp/mudrava-backups-*/direct-restore-ui.mudrava"]);
    }
});
