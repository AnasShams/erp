# Putting the ERP online (Render)

The repo contains everything Render needs: `Dockerfile`, `deploy/start.sh` (migrates on every start, refuses to serve if a migration fails) and `render.yaml` (web service + PostgreSQL). After the one-time setup below, **every push to `main` redeploys by itself** (about 3-5 minutes).

## One-time setup (about 5 minutes, needs your own Render account)
1. Sign up at render.com (GitHub login is easiest) and allow it to read the `AnasShams/erp` repository.
2. **New > Blueprint**, pick the repository. Render reads `render.yaml`, shows a web service `practice-erp` and a database `erp-db`. Click **Apply**.
3. When it asks for `APP_URL`, leave it empty for now. After the first deploy copy the address Render shows (like `https://practice-erp-xxxx.onrender.com`), put it in the service's **Environment** tab as `APP_URL`, and let it redeploy once. Verification and invitation emails use this address.
4. Open the address and use **Create an account** to register your own organisation.

## Things to know
- **Email:** `MAIL_MAILER=log`, so verification and invitation links are printed in the service's **Logs** tab, not sent. Copy the link from there. To send real email, add `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` in Environment (Brevo, Postmark, SES, Mailgun all work).
- **Free plan:** the web service sleeps after ~15 minutes idle (first visit takes ~30 s) and the free database expires after 30 days. Switch both plans to paid in `render.yaml` before anyone depends on it.
- **Open signup:** anyone with the link can create an account. Fine for trying out; add an invite-only switch before sharing it widely.
- **No demo data:** the database starts empty. The seeder (with known passwords) is deliberately not run on a public site.
- **Custom domain later:** add it under Settings > Custom Domains, then update `APP_URL`.
- **Backups:** the free database has none. `bin/backup.sh` needs a role with BYPASSRLS; ask Render's support or move to a plan/host that allows creating one.

## Platform owner portal (`/platform`)
This is where you, the product owner, see every organisation and can suspend one. It is a separate login from the ERP itself and always needs an authenticator app (Google Authenticator, 1Password, Authy...).

**First owner on Render (no shell on the free plan):**
1. In the service's **Environment** tab set `PLATFORM_OWNER_EMAIL` and `PLATFORM_OWNER_PASSWORD` (at least 12 characters; use a password you use nowhere else). Save; Render redeploys and creates the account.
2. Open `https://<your-address>/platform/login`, sign in, and follow the screen to add the key to your authenticator app. Enter the 6-digit code to finish.
3. **Delete both variables afterwards.** They are only used while no platform account exists.

On a machine with a shell: `php artisan platform:create-user you@example.com --role=owner` (asks for the password). Roles: `owner` and `admin` can suspend or reactivate; `support` can only look.

## AI assistant (optional, free to start)
The chat button is shown only when `AI_API_KEY` is set **and** the organisation's plan has the AI switch on (Starter off; Business 100 and Firm 300 messages a month, editable under Platform > Plans).
1. Create a free key at Google AI Studio (aistudio.google.com) and set `AI_API_KEY` in Render's Environment tab (and in `.env` locally). The defaults use Google's Gemini through its OpenAI-compatible address with model `gemini-3.5-flash-lite`; if Google has renamed the model, set `AI_MODEL`.
2. Another provider that speaks the OpenAI chat format (Groq, OpenRouter, a paid Claude gateway) needs only `AI_BASE_URL`, `AI_API_KEY` and `AI_MODEL`; no code change.
3. **Free tiers may keep and train on what you send, and have low daily limits.** Use them with demo and pilot data you are comfortable sharing, and tell pilot customers. Move to a paid key before real customer data goes through it.

## Wiping test data (organisations, users, businesses)
Use this when the live site is full of your own test signups and you want a clean start. It deletes every organisation, company, user, invitation, subscription, access grant and all business records. It **keeps** the plans, the platform owner account and the code, and signs everyone out.

1. In the Render dashboard open the database `erp-db` > **Connections** and copy the **External Database URL**. Never commit it or paste it into a chat.
2. From the project folder on your machine, first look (nothing is deleted without the confirm flag; it prints the target and the counts):
   ```bash
   DB_URL='<the external url>' php artisan erp:wipe-tenant-data
   ```
3. Check the database name it printed is the Render one, then run it for real, repeating that exact name:
   ```bash
   DB_URL='<the external url>' php artisan erp:wipe-tenant-data --confirm-database=<that database name>
   ```
4. Open the site and register again.

This cannot be undone and there is no backup on the free database. Never run it against a database with real customers. Locally, `php artisan migrate:fresh --seed --force` resets `erp_saas` to the demo data instead.

## Paying for a plan (Tap Payments)

Plans are paid with Tap's hosted payment page. Without `TAP_SECRET_KEY` the Plan & usage page says "contact us" and nothing else changes.
1. Create a Tap account, open its dashboard and copy the **test secret key** (starts `sk_test_`). Set it as `TAP_SECRET_KEY` in the host's environment (Render: Environment tab). Never put it in code, chat or git.
2. In the platform portal open Plans and set each plan's monthly and yearly price (SAR). A plan with no price is not sold online.
3. As an organisation admin open Plan & usage, choose a plan and pay with one of Tap's test cards (the Tap documentation lists them; `4508750015741019`, any future expiry, CVV 100 is one that Tap lists). Tap then sends the person back, and also calls `/billing/webhook` (signed with the same secret key). Whichever arrives first extends the subscription; the other changes nothing.
4. Going live later: replace the key with the live key and complete Tap's business checks. No code change.

Each paid plan payment gets a numbered receipt (RCPT-000001, a PDF from the Payments list on Plan & usage). The platform portal shows every organisation's payments on its page. Set `BILLING_ISSUER_NAME`, `BILLING_ISSUER_VAT`, `BILLING_ISSUER_CR` and `BILLING_ISSUER_ADDRESS` so the receipt says who it comes from. The receipt says it is not a tax invoice: the tax invoice for the subscription itself must come from your own ZATCA-registered company.

Not built yet: automatic renewal (saved cards) and refunds.
