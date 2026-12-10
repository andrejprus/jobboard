import { expect } from '@playwright/test';

export async function signIn(page, account, destination) {
    await page.goto('/login' + (destination ? `?redirect=${encodeURIComponent(destination)}` : ''));
    await page.getByLabel('Email address').fill(`${account}@example.com`);
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

export async function currentAccount(page) {
    const response = await page.request.get('/api/user', { headers: sessionHeaders(page) });
    expect(response.ok()).toBe(true);
    return response.json();
}

export function sessionHeaders(page) {
    return { Accept: 'application/json', Origin: new URL(page.url()).origin };
}

export async function chooseCountry(page, field, name) {
    await page.getByRole('combobox', { name: field, exact: true }).fill(name);
    await page.getByRole('listbox', { name: field, exact: true }).getByRole('option', { name }).click();
}

export async function registerCandidate(page, email) {
    await page.goto('/register/candidate');
    await page.getByLabel('First name').fill('Aistė');
    await page.getByLabel('Last name').fill('Jonaitė');
    await page.getByRole('textbox', { name: 'Email address', exact: true }).fill(email);
    await chooseCountry(page, 'Your country', 'Lithuania');
    await page.getByLabel('Preferred language').selectOption('en');
    await page.locator('#password').fill('Candidate browser verification fixture');
    await page.locator('#password_confirmation').fill('Candidate browser verification fixture');
    await page.getByRole('checkbox', { name: /accept the JobBoard terms/i }).check();
    await page.getByRole('button', { name: /create account/i }).click();
    await expect(page).toHaveURL(/\/email\/verify/);
}

export function pdfDocument() {
    const stream = 'BT /F1 14 Tf 50 700 Td (Fixture candidate resume) Tj ET';
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`,
    ];
    let text = '%PDF-1.4\n';
    const offsets = [0];
    for (const [index, document] of objects.entries()) {
        offsets.push(text.length);
        text += `${index + 1} 0 obj\n${document}\nendobj\n`;
    }
    const table = text.length;
    text += `xref\n0 ${offsets.length}\n0000000000 65535 f \n`;
    for (const offset of offsets.slice(1)) text += `${String(offset).padStart(10, '0')} 00000 n \n`;
    return Buffer.from(text + `trailer\n<< /Size ${offsets.length} /Root 1 0 R >>\nstartxref\n${table}\n%%EOF\n`);
}
