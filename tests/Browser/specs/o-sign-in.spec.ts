import { op, resetLink, unique } from '../support/app';
import { expect, password, register, signIn, signOut, test, verifyByEmailLink } from '../support/fixtures';
import { totpCode } from '../support/totp';

/** Every way into an account, through the forms a person uses. Two-factor is turned on in the settings, with the password confirmed first. */
test.describe('O. Signing in', () => {
    test('a new person confirms their email, turns two-factor on, and signs in with a code and with a recovery code', async ({ page }) => {
        test.setTimeout(150_000);
        op({ op: 'clear-rate-limits' });
        const email = await register(page, 'Lerato Signin');
        await verifyByEmailLink(page, email);

        // Without two-factor: a wrong password is refused, the right one goes straight in.
        await page.goto('/home');
        await signOut(page);
        await page.goto('/login');
        await page.getByLabel('Email').fill(email);
        await page.locator('#password').fill('not-the-password');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByRole('alert').first()).toBeVisible();
        await page.getByLabel('Email').fill(email);
        await page.locator('#password').fill(password());
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/(home|onboarding\/business)$/);

        // Two-factor on: a wrong password does not open it, the right one does, and it starts only after a first code.
        await page.goto('/user/profile');
        await page.getByRole('button', { name: 'Enable', exact: true }).click();
        const ask = page.getByLabel('Your password, to confirm it is you').filter({ visible: true });
        await ask.fill('not-the-password');
        await page.getByRole('button', { name: 'Confirm', exact: true }).filter({ visible: true }).click();
        await expect(page.getByText(/password (is|was|does)|did not match|incorrect/i).filter({ visible: true }).first()).toBeVisible();
        await ask.fill(password());
        await page.getByRole('button', { name: 'Confirm', exact: true }).filter({ visible: true }).click();
        const key = (await page.locator('p').filter({ hasText: /Setup key:/ }).innerText()).split(':')[1].trim();
        await page.getByLabel('Code from your authenticator app').fill(totpCode(key));
        await page.getByRole('button', { name: 'Confirm and turn on' }).click();
        await expect(page.getByText('You have enabled two factor authentication.')).toBeVisible();
        const recovery = (await page.getByText(/^[A-Za-z0-9]{10}-[A-Za-z0-9]{10}$/).first().innerText()).trim();
        expect(recovery).toMatch(/^\w+-\w+$/);

        // In with a code: a wrong one is refused. A code works once, so the next time step is used.
        await page.goto('/home');
        await signOut(page);
        const passwordStep = async () => {
            // Five sign-ins a minute for one account; this journey makes six.
            op({ op: 'clear-rate-limits' });
            await page.goto('/login');
            await page.getByLabel('Email').fill(email);
            await page.locator('#password').fill(password());
            await page.getByRole('button', { name: 'Sign in' }).click();
            await expect(page).toHaveURL(/\/two-factor-challenge$/);
        };
        await passwordStep();
        await page.locator('#code').fill('000000');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).not.toHaveURL(/\/home$/);
        await passwordStep();
        await page.locator('#code').fill(totpCode(key, Date.now() + 30_000));
        await page.getByRole('button', { name: 'Sign in' }).click();
        await expect(page).toHaveURL(/\/(home|onboarding\/business)$/);

        // In with a recovery code, once.
        for (const accepted of [true, false]) {
            if (accepted) {
                await page.goto('/home');
                await signOut(page);
            }
            await passwordStep();
            await page.getByRole('button', { name: 'Use a recovery code' }).click();
            await page.locator('#recovery_code').fill(recovery);
            await page.getByRole('button', { name: 'Sign in' }).click();
            if (accepted) {
                await expect(page).toHaveURL(/\/(home|onboarding\/business)$/);
                await page.goto('/home');
                await signOut(page);
            } else {
                await expect(page).not.toHaveURL(/\/(home|onboarding\/business)$/);
            }
        }
    });

    test('a person who forgot their password chooses a new one from the emailed link', async ({ page }) => {
        op({ op: 'clear-rate-limits' });
        const email = `${unique('forgot-')}@browser-tests.example.com`;
        op({ op: 'make-user', name: 'Fikile Forgot', email });

        // An address with an account and one without get the same answer.
        const answers: string[] = [];
        for (const address of [`${unique('nobody-')}@browser-tests.example.com`, email]) {
            await page.goto('/forgot-password');
            await page.getByLabel('Email').fill(address);
            await page.getByRole('button', { name: 'Send the reset link' }).click();
            answers.push(await page.getByRole('status').filter({ hasText: 'If an InfoDot account uses that address' }).innerText());
        }
        expect(answers[1]).toBe(answers[0]);

        // The email goes out after the answer, so give it a moment.
        await expect(() => resetLink(email)).toPass({ timeout: 10_000 });
        await page.goto(resetLink(email));
        const chosen = `${password()}-new`;
        await page.getByLabel('New password', { exact: true }).fill(chosen);
        await page.getByLabel('Confirm new password').fill(chosen);
        await page.getByRole('button', { name: 'Save the new password' }).click();
        await expect(page).toHaveURL(/\/login$/);

        for (const [typed, lands] of [[password(), /\/login$/], [chosen, /\/(home|onboarding\/business)$/]] as const) {
            await page.getByLabel('Email').fill(email);
            await page.locator('#password').fill(typed);
            await page.getByRole('button', { name: 'Sign in' }).click();
            await page.waitForLoadState('networkidle');
            await expect(page).toHaveURL(lands);
        }
    });

    test('a moderator signs in with their two-factor code', async ({ page }) => {
        const email = `${unique('mod-')}@browser-tests.example.com`;
        op({ op: 'make-user', name: 'Musa Moderator', email, moderator: true });
        await signIn(page, email);
        await expect(page.getByRole('button', { name: 'Account menu' })).toBeVisible();
    });
});
