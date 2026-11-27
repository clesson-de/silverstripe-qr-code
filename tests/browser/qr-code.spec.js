import { expect, test } from '@playwright/test';

test('page creates and downloads actual PNG/SVG results on desktop and mobile', async ({ page }) => {
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.goto('/qr-generator');
  await page.getByLabel('URL', { exact: true }).fill('https://example.org/browser-check');
  await page.getByLabel('Image size (pixels)').fill('511');
  for (const format of ['png', 'svg']) {
    await page.getByLabel('Download format').selectOption(format);
    await expect(page.getByRole('button', { name: 'Download QR code' })).toBeDisabled();
    await page.getByRole('button', { name: 'Create QR code' }).click();
    const preview = page.getByAltText('Generated QR code preview');
    await expect(preview).toBeVisible();
    await expect.poll(() => preview.evaluate(image => [image.naturalWidth, image.naturalHeight])).toEqual([511, 511]);
    const downloadEvent = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Download QR code' }).click();
    const download = await downloadEvent;
    expect(download.suggestedFilename()).toBe(`qr-code.${format}`);
    expect(await download.failure()).toBeNull();
  }
  await page.setViewportSize({ width: 375, height: 812 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  await page.getByLabel('Foreground color').focus();
  await expect(page.getByLabel('Foreground color')).toBeFocused();
  expect(errors).toEqual([]);
});

test('optional Elemental page renders independent generators', async ({ page }) => {
  test.skip(process.env.QR_TEST_ELEMENTAL !== '1', 'The optional Elemental fixture is not installed.');
  let bootstraps = 0;
  page.on('request', request => { if (request.url().endsWith('/qr-code/config')) bootstraps += 1; });
  await page.goto('/qr-elements');
  const apps = page.locator('[data-qr-code-app]');
  await expect(apps).toHaveCount(2);
  await apps.nth(0).getByLabel('URL', { exact: true }).fill('https://example.org/first');
  await apps.nth(0).getByRole('button', { name: 'Create QR code' }).click();
  await expect(apps.nth(0).getByAltText('Generated QR code preview')).toBeVisible();
  await expect(apps.nth(1).getByRole('button', { name: 'Download QR code' })).toBeDisabled();
  await expect(apps.nth(1).getByLabel('URL', { exact: true })).toHaveValue('');
  await apps.nth(1).getByLabel('URL', { exact: true }).fill('https://example.org/second');
  await apps.nth(1).getByRole('button', { name: 'Create QR code' }).click();
  await expect(apps.nth(1).getByAltText('Generated QR code preview')).toBeVisible();
  await expect(apps.nth(0).getByLabel('URL', { exact: true })).toHaveValue('https://example.org/first');
  expect(bootstraps).toBe(1);
});

test('real multipart logos require H and render in both formats', async ({ page }) => {
  await page.goto('/qr-generator');
  await page.getByLabel('URL', { exact: true }).fill('https://example.org/logo');
  const png = await page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 80;
    canvas.height = 40;
    const context = canvas.getContext('2d');
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, 80, 40);
    return canvas.toDataURL('image/png').split(',')[1];
  });
  await page.getByLabel('Logo (optional)', { exact: true }).setInputFiles({
    name: 'logo.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64')
  });
  await expect(page.getByLabel('Error correction')).toHaveValue('H');
  await expect(page.getByLabel('Error correction')).toBeDisabled();
  for (const format of ['png', 'svg']) {
    await page.getByLabel('Download format').selectOption(format);
    await page.getByRole('button', { name: 'Create QR code' }).click();
    await expect(page.getByAltText('Generated QR code preview')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Download QR code' })).toHaveAttribute('download', `qr-code.${format}`);
  }
  await page.getByRole('button', { name: 'Remove logo' }).click();
  await expect(page.getByRole('button', { name: 'Download QR code' })).toBeDisabled();
  await expect(page.getByLabel('Error correction')).toBeEnabled();
});
