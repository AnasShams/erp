# Trying everything on the Render site

You can do both guides (`docs/TESTING_WORKFLOW.md` and `docs/SAAS_WALKTHROUGH.md`) on the live site. Four things differ from the local instructions in them. Everything else is the same.

## 1. Get a clean site with demo data (about 5 minutes, on your own computer)

The live database starts empty and has no demo accounts. Load the same demo data the guides assume:

1. In Render open the database `erp-db` > **Connections** and copy the **External Database URL**. Keep it out of chats and git.
2. If the site already has your earlier test signups, empty it first (this keeps plans and the platform owner):
   ```bash
   DB_URL='<url>' php artisan erp:wipe-tenant-data
   ```
   It prints the target and does nothing. Check the database name, then repeat it with `--confirm-database=<that name>`.
3. Load the demo company, five role users and sample data. Choose a strong password for the demo accounts, because anyone who guesses `admin@erp.test` could otherwise sign in:
   ```bash
   DB_URL='<url>' DEMO_PASSWORD='<a strong password you invent>' php artisan db:seed --force
   ```
4. Open your Render address. Sign in as `admin@erp.test` with that password. The guide's "password is `password`" now means your DEMO_PASSWORD.

## 2. What to skip in the two guides

- **TESTING_WORKFLOW "Start":** skip `php artisan serve` and the setup script; use your Render address. "To start over" becomes steps 2 and 3 above, not `migrate:fresh`.
- **SAAS_WALKTHROUGH "Setup":** skip steps 1 to 3. The memberships switch is already on, and the emails are described below.

## 3. Emails and links

Nothing is sent. Every verification, invitation and password-reset link is printed in the service's **Logs** tab on Render. Open Logs, search for `verify-email`, `invitations/accept` or `reset-password`, and copy the whole URL. Links use your `APP_URL`, so it must be your Render address.

## 4. The platform owner (SAAS_WALKTHROUGH Part C)

Render's free plan has no shell, so C1 works differently:

1. In the service's **Environment** tab add `PLATFORM_OWNER_EMAIL` and `PLATFORM_OWNER_PASSWORD` (12+ characters, used nowhere else). Save; Render redeploys.
2. Open `/platform/login`, sign in, set up the authenticator as in C2 and C3.
3. Delete both variables afterwards.

If a platform owner already exists from earlier, just sign in at `/platform/login`.

## Things that will look odd, and are fine

- The first visit after 15 idle minutes takes about 30 seconds (free plan sleeping).
- Email addresses are unique across the whole site, so the example addresses in the walkthrough must not already be registered. Use your own variants if one is taken.
- The demo organisation is on an active plan with no end date. The walkthrough's Part D changes plans and dates, which also works on it; put it back to Business, active, no end date afterwards.
- When you are done, run the wipe from step 2 so the public site is empty again.
