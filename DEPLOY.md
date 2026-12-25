# Deploying to Laravel Cloud

Checklist for putting the app online for a real company. Steps marked
**(check)** depend on Laravel Cloud's current dashboard and plans: confirm them
there, since names and prices change.

For a client's own server or VPS, see [docs/installation-sur-site.md](docs/installation-sur-site.md)
instead (Docker). Never set `APP_ON_PREMISE` on Laravel Cloud: it turns off billing, sign-up and the platform.

## 0. Before you start

- Commit and push everything to GitHub (`main`).
- Decide the data region. The app stores personal data (salaries, CIN, CNSS
  numbers, documents). Choose an EU region. Moroccan law 09-08 generally
  requires a declaration to, or authorization from, the CNDP to send personal
  data abroad. Settle this with the company before real data goes in.

## 1. Create the application

1. In Laravel Cloud: **New application** → connect the GitHub repository → branch `main`.
2. Region: EU **(check)** which ones are offered.
3. PHP **8.4**. The lock file does not support PHP 8.5 yet.
4. Plan: Sandbox is fine to try things out. For a real company, use a paid plan
   so the app never hibernates **(check)** current pricing.

## 2. Resources

- **Database:** create a MySQL database and attach it to the environment.
  Cloud fills in the `DB_*` variables. Turn on backups and confirm how long
  they are kept **(check)** what the plan includes.
- **Bucket (required):** create a *private* bucket and attach it with the disk
  name **`uploads`**. All uploaded files go there: employee and leave documents,
  CVs, the company logo and Excel imports. Without it, every deploy erases them.
  Locally, the `uploads` disk is simply `storage/app/private`.
- **Scheduler:** turn it on (it runs `schedule:run` every minute). Without it,
  nothing below happens:

  | Command | When (Morocco time) | What |
  |---------|--------------------|------|
  | `reminders:send` | weekdays 08:00 | Morning reminders to managers and HR |
  | `invoices:generate` | every day 05:00 | Invoices due that day (monthly on the 1st, yearly on their anniversary, complements); never twice |
  | `companies:delete-closed` | every day 03:00 | Deletes the data of accounts closed 30 days ago |
  | `demo:refresh` | every day 02:30 | Rebuilds the public demo company (`demo.{domain}`), nothing else |
  | `departures:close` | every day 01:00 | Deactivates the accounts of employees whose last day has passed and ends their contract |
  | `imports:prune` | every day 01:30 | Deletes the files of Excel imports: never confirmed (1 day), rejected rows (30 days) |
  | `audit:verify` | every day 04:00 | Checks that no access log was changed outside the app; a broken one is reported to Sentry |

  The access logs are sealed with a key derived from `APP_KEY`. If `APP_KEY`
  ever changes, keep the old one in `APP_PREVIOUS_KEYS`: without it every log
  shows as broken (and encrypted personal data can no longer be read).

  A missed day is caught up the next: `invoices:generate --date=YYYY-MM-DD`
  also replays a given day by hand.
- **Queue worker:** not needed. Nothing is queued (`QUEUE_CONNECTION=sync`).

## 3. Environment variables

Copy `.env.production.example` into the environment's variables and fill in:

- `APP_URL`: the platform's `https://` address, without a subdomain
  (`https://tadbir-rh.ma`). Each company works on `https://{slug}.tadbir-rh.ma`; links in
  e-mails are built from `APP_URL` with the company's subdomain.
- `APP_DOMAIN`: only if it differs from the host of `APP_URL` (`tadbir-rh.ma`).
- `APP_SINGLE_ADDRESS`: leave it out. Without a domain (`*.laravel.cloud`), every
  company shares the one address by itself (section 5).
- Leave `SESSION_DOMAIN` empty: each company's sign-in cookie must stay on its
  own subdomain.
- `MAIL_MAILER=smtp`: without it nothing is sent, and nothing says so.
- `MAIL_USERNAME` / `MAIL_PASSWORD`: the Brevo SMTP login and key. When sending
  fails, a sign-up still goes through, but the new Administrateur can't enter
  their space before confirming their address: the page offers to send the
  e-mail again, and the error is in the logs (and Sentry).
- `MAIL_FROM_ADDRESS`: a sender address verified in Brevo.
- `SENTRY_LARAVEL_DSN`: from a new Laravel project in sentry.io. Leave it empty
  to keep Sentry off.
- `BILLING_ISSUER_NAME`, `_ADDRESS`, `_CITY`, `_ICE`, `_EMAIL`: who issues the
  invoices, printed on their PDF (the name defaults to `APP_NAME`). Prices and
  delays are in `config/billing.php`.
- `CACHE_STORE=database`: one-time links (sign-up, support access) live in the
  cache and must be seen by every server.

## 4. Build and deploy commands

Build:

```
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

Deploy:

```
php artisan migrate --force
```

Cloud runs the config, route and view caches itself **(check)**. If it doesn't,
add `php artisan optimize` to the deploy commands.

## 5. Domain

**Without a domain** (the free `https://….laravel.cloud` address) there is
nothing to do here. That address has no subdomains, so the app puts every
company on it (`CompanyHost::single()`):

- **Se connecter** is the same page for everyone: the e-mail opens the space of
  the account's company. One browser is signed in to one company at a time.
- **Créer mon espace** asks for no address and lands in the new space.
- A company's careers page is `/carrieres?espace={slug}` (the link in
  **Recrutement** opens it, ready to share); an attestation's QR code opens its
  own company; « Essayer la démo » works from the home page.
- The platform administration is at `/plateforme`, with its own accounts.

In the sections below, read `/plateforme` for `admin.tadbir-rh.ma` and the common
sign-in page for a company's subdomain.

**With a domain, now or later**, set `APP_URL` to it and deploy: each company
gets its subdomain (its slug; seen on the platform's companies list) and keeps
its data. Tell people their new address: careers links and attestation QR codes
made before point to the `laravel.cloud` address and stop working there.
Programs connected with a key (**Connexions API**) keep working on it: the key,
not the address, names the company.

Add **two** domains in the environment: the bare domain (`tadbir-rh.ma`) and the
wildcard (`*.tadbir-rh.ma`). The wildcard serves every company (`{slug}.tadbir-rh.ma`)
and the platform administration (`admin.tadbir-rh.ma`). Create the DNS records Cloud
shows you for both (the wildcard is a `*` record) and wait until both show a
valid certificate: HTTPS is automatic, but the wildcard gets its own
certificate, so check it is issued before telling anyone their address.

The bare domain is the public site: presentation, prices, sign-up
(`/creer-mon-espace`) and a sign-in page that asks for the space's address.
It belongs to no company. Subdomains that can never be a company (`admin`,
`www`, `api`, `mail`…) are listed in `App\Support\CompanyHost::RESERVED`.

## 6. First login

The database starts empty. Create the platform administrator from the Cloud
command runner (it asks for the name and a 12-character password; where the
runner can't answer questions, use the second form):

```
php artisan platform:admin you@tadbir-rh.ma --name="Votre nom"
php artisan tinker --execute="App\Models\PlatformAdmin::create(['name' => 'Votre nom', 'email' => 'you@tadbir-rh.ma', 'password' => 'a-long-password-to-change']);"
```

Sign in on `https://admin.tadbir-rh.ma`. Companies then sign themselves up on
`https://tadbir-rh.ma/creer-mon-espace`; each lands on its own subdomain.

A company that used the app before multi-company is company #1 (its address:
see section 8). If it has no Administrateur yet, create one once:

```
php artisan tinker --execute="app(App\Support\CurrentCompany::class)->run(1, fn () => App\Models\User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.ma', 'password' => 'change-me', 'role' => 'admin', 'email_verified_at' => now()]));"
```

Then sign in on its subdomain, change the password, and fill in **Entreprise**
(company settings, sites), departments and holidays before importing employees.

> Never run `demo:reset` on the company's environment: it erases all data.
> It refuses to run when `APP_ENV=production`.

## 7. After going live

- Send a test e-mail (forgotten password) to check Brevo.
- Sign a test company up on `https://tadbir-rh.ma/creer-mon-espace`: it must land
  signed in on its own subdomain and receive the e-mail to verify its address.
  (The one-time sign-in link is kept in the cache: keep `CACHE_STORE=database`
  so every server sees it.)
- Upload a document, deploy again, and check the document is still there.
- Trigger a test error and check it reaches Sentry.
- Check the next morning that the reminders were sent.
- On the 1st of the next month, check the platform's company pages: last
  month's invoices are there, and their PDF shows your issuer details.
- Sign in to `https://admin.tadbir-rh.ma` and check the dashboard counts your test
  company; then close the test company from its **Abonnement** page (it is
  deleted 30 days later).

## 8. Once, after deploying multi-company

Files uploaded before multi-company sit in `documents/`, `employee-documents/`,
`candidates/` and `company/`. They keep working where they are; to store them
like new uploads (`companies/{id}/…`), run once — first to see, then to move:

```
php artisan files:move-to-companies --dry-run
php artisan files:move-to-companies
```

Running it again is harmless: it only moves what is still in the old folders.

From 8.23 each company has its own address. Company #1's subdomain was made
from its name when multi-company was deployed: check it, change it if needed,
and tell its users their new address (the old one asks for it and sends them on).

```
php artisan tinker --execute="echo App\Models\Company::find(1)->slug;"
```

## The public demo (« Essayer la démo », 9.5)

Run `php artisan demo:refresh` once after deploying: it creates the demo
company *Atlas Distribution* at `demo.{domain}` (status `demo`), and the home
page then shows « Essayer la démo ». The scheduler rebuilds it every night.
It touches no other company, so it is safe in production. The demo is
read-only for everyone, its accounts (`@demo-atlas.test`) never receive
e-mail, and it is never invoiced, reminded or counted on the platform.

## A demo platform (portfolio)

Create a second environment (Sandbox plan) with `APP_ENV=demo`, its own database
and bucket, and add a scheduled reset. Use a separate environment because
`demo:reset` refuses to run in production. It loads five fictional companies
(Atlas Distribution, a yearly one, a late payer in read-only, an inactive one, a
new sign-up) with a year of invoices, and a platform administrator
(`admin@plateforme-demo.test` / `demo-plateforme`): change that password if the
demo is public.
