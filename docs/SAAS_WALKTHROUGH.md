# Walkthrough: the SaaS side (signup, people, platform, plans, firms, support)

`docs/TESTING_WORKFLOW.md` covers the business screens (sales, purchases, stock, accounting, VAT, reports,
closing, bank). **This file covers everything about running it as a service.** Do that guide's Parts 1 to 13
first if you have not, or at least Parts 1 to 5, so there is data to look at.

Write OK, or what felt wrong, in the Result column.

## Setup (once, on your machine)

1. In `.env` set `ERP_USE_MEMBERSHIPS=true` (the SaaS features are off without it), then `php artisan config:clear`.
2. Mail goes to the log, not to an inbox. Every "email" below is a link you copy from the last lines of
   `storage/logs/laravel.log` (search for `http://localhost:8000/`).
3. Start it: `php artisan serve`, open http://127.0.0.1:8000.
4. You need an authenticator app on your phone (Google Authenticator, Microsoft Authenticator, 1Password...) for Part C.
5. Use separate browser profiles or private windows to be two people at once.

Naming used below: **Business** = a normal company signing up; **Firm** = an accounting firm.

## Part A: sign up and verify

| # | Do | Expect | Result |
|---|---|---|---|
| A1 | Sign out. Open /register. Fill: your name, `owner1@test.local`, a 10+ character password twice, organisation "Zaid Trading", company "Zaid Trading LLC". Leave the firm box unticked > Create account | You land on a "verify your email" page; the dashboard is not reachable | |
| A2 | Try to open /dashboard and /products by typing the address | Sent back to the verify page | |
| A3 | Copy the verification link from the log and open it | Verified; you reach the dashboard. A banner says "Free trial: 14 days left" | |
| A4 | Left menu | You see Plan & usage, Accountant access, Support access, Users, Roles & permissions, Companies. No "Clients" | |
| A5 | Plan & usage | Business plan, trialing, ends in 14 days, limits for users and companies with usage counts | |
| A6 | Sign out. Register again with the same email | Refused: already used | |
| A7 | /forgot-password with `owner1@test.local`, copy the reset link from the log, set a new password, sign in | Works once; the same link a second time is refused | |

## Part B: people, roles and invitations (as owner1)

| # | Do | Expect | Result |
|---|---|---|---|
| B1 | Users > Invite by email: `clerk@test.local`, role Sales, tick the company > Send | "Invitation sent". It is listed as pending | |
| B2 | Copy the invitation link from the log. In a private window open it, fill name and password | Account created, you are signed in as Sales: menu shows only sales screens | |
| B3 | Open the same invitation link again | Refused: used or expired | |
| B4 | Back as owner1: invite `second@test.local` and then press Resend | A new link is issued; the old link no longer works | |
| B5 | Revoke an open invitation, then try its link | Refused | |
| B6 | Roles & permissions: create a role "Cashier" with only invoice view and pay permissions; assign it to a user from Users > Edit | That user sees only invoices, can record a payment, cannot void | |
| B7 | Users: try to give someone the Owner role from the form | Not offered (owner exists only from signup) | |
| B8 | Companies: create "Zaid Branch". Give the clerk access to it only. Sign in as the clerk | The clerk can switch company and sees branch data separately | |
| B9 | As the clerk, type /users, /companies, /subscription in the address bar | Forbidden | |

## Part C: the platform portal (you, the vendor)

| # | Do | Expect | Result |
|---|---|---|---|
| C1 | In a terminal: `php artisan platform:create-user you@yourcompany.com --name="Your Name" --role=owner` and type a 12+ character password | "Created" | |
| C2 | Open /platform/login, sign in with it | Not logged in yet: it asks you to set up the authenticator and shows a secret / QR | |
| C3 | Add it to your authenticator app and enter the 6 digit code | You reach the Organisations list | |
| C4 | Sign out and back in; enter the same code again straight away | Refused (a code works once); the next code works | |
| C5 | Enter a wrong password three times | Refused each time; the attempts show in the platform Audit log | |
| C6 | Organisations: search "Zaid", open it | Companies, people and roles, usage vs limits, subscription, support section. No invoices or business records anywhere | |
| C7 | Try /platform while signed in as a normal tenant user, and a tenant page while signed in to /platform | Neither works | |
| C8 | Suspend "Zaid Trading" with a reason | Status suspended. As owner1: "This organisation is suspended" on the next click | |
| C9 | Reactivate it | owner1 works again. Both actions appear in the platform Audit log | |
| C10 | Users (platform) | A global user search shows owner1 and the clerk with their organisation | |

## Part D: plans, trial and limits

| # | Do | Expect | Result |
|---|---|---|---|
| D1 | Platform > Plans | Starter, Business, Firm with their limits. Edit a limit and save; it shows in the history | |
| D2 | Platform > Zaid Trading > Subscription: set plan Starter, Save | owner1's Plan & usage shows Starter; Accounting disappears from the menu and /accounting/journal is refused | |
| D3 | As owner1, Users: the Starter limit is 3 users. Invite until you pass it | "Your plan allows 3 (users). Ask us to move you to a bigger plan." Pending invitations count too | |
| D4 | Companies: Starter allows 1 company. Try a second | Refused with the limit message | |
| D5 | Platform: set plan Business and the end date to yesterday | owner1 sees "ended... You can look but not change": GET pages work, every change is refused | |
| D6 | Set the end date to 10 days ago | Locked: nothing opens except the message. Data is not deleted | |
| D7 | Set status active, end date empty | Fully working again | |

## Part E: accounting firms and client access

Use two profiles: Firm and Client. Sign up a **Firm** with the box ticked: `partner@firm.local`, organisation "Numbers & Co", company "Numbers books".
The client can be "Zaid Trading" (owner1), with some sales and an invoice in it.

| # | Do | Expect | Result |
|---|---|---|---|
| E1 | As the firm, left menu | "Clients" is there; Plan & usage shows the Firm plan | |
| E2 | As owner1: Accountant access | Shows a 12 character connection code | |
| E3 | As the firm: Clients > enter the code and a note > Send request. Also try a wrong code | A request is created; the wrong code gives "No organisation uses that code" | |
| E4 | As owner1: Accountant access shows the request. Tick Accounting and Reports, tick one company, leave "Look only" ticked, set an end date next month > Approve | The firm now appears under "Who has access" | |
| E5 | As the firm: Clients > Open | Banner "Working inside Zaid Trading for Numbers & Co (look only)". Journal and reports open | |
| E6 | Try to create a journal entry or edit a product | Refused (look only). /users, /audit, /access are forbidden | |
| E7 | As owner1: Audit log and Accountant access activity | Shows "opened" and the firm's name on the entries | |
| E8 | As owner1: End access. As the firm, press any link | Sent back to Clients with "Your access ... has ended" | |
| E9 | Approve again as "can change" with Sales, and open it as the firm. Create a product | Works; the change shows in the client's audit log with a "Via" column naming the firm | |
| E10 | As the firm's owner: Clients > "Who may open each client": tick only yourself. Sign in as a second firm person | The second person no longer sees that client; yourself is unaffected | |
| E11 | Firm > Back to my firm | Back at the firm's own books | |

## Part F: support access (you entering a customer, with their permission)

| # | Do | Expect | Result |
|---|---|---|---|
| F1 | Platform: open Zaid Trading > Support access | "The organisation has not opened support access" and no way in | |
| F2 | As owner1: Support access > 1 hour, note "help with VAT" > Open | A row says Open until... | |
| F3 | Platform: refresh the organisation page > Enter, read-only | Banner "Support view of Zaid Trading, read-only". You can browse, not change anything | |
| F4 | Try /users and /audit inside the support view | Forbidden | |
| F5 | As owner1: Support access | Every page you opened is listed with your name | |
| F6 | As owner1: Close now. As platform staff, press a link | Sent back to the platform; the window is gone | |

## Part G: two organisations, one person

| # | Do | Expect | Result |
|---|---|---|---|
| G1 | Invite the same email (owner1) into a second organisation (from another owner) and accept while signed in | After sign-in an organisation chooser appears | |
| G2 | Pick each organisation | Different companies, data and roles; nothing from the other is visible | |
| G3 | Open an order URL from one organisation while inside the other | Not found | |

## Start over

To erase your test organisations and users and keep plans and platform accounts, see "Wiping test data" in `docs/DEPLOY.md`.
