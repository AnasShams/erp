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
