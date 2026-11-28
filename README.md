# PraeWorks site — contact leads, settings and journal

The site is a single static `public/index.html` (hash-routed). All ten contact
forms are now rendered from one shared `<template>`, so there is one form to
maintain.

## What was added

- **Unified form** — name, company, email, at least **3** services (chips from the database), an "Others" text field, and project details. Required fields, email format, service count and "Others" text are validated in the browser and again on the server.
- **Storage** — every submission is inserted into `contact_leads`.
- **Email** — a notification goes to the configured address (default `info@praeworks.com`) with a reply-to of the visitor. An optional thank-you email is sent to the visitor.
- **Database configuration** — recipients, subject templates, service options, minimum selection count, SMTP credentials and site contact details live in `website_settings`, editable in the admin panel.
- **Blog** — posts live in `blog_posts`. The Journal listing and articles are rendered from the database; `/blog/<slug>` loads the matching published post.
- **Admin** — `/backofficeadmin/` for leads, articles and settings (default password `praeworks` — change it in Admin → Settings).

## Local setup (Herd)

1. MySQL is already configured at `127.0.0.1` as `root` / `root`. Apply the schema:
   ```bash
   php database/migrate.php
   ```
   This creates `website_settings`, `contact_leads` and `blog_posts` and seeds
   defaults. Re-running it is safe.
2. Open `https://praeworks.test/` for the site and `https://praeworks.test/backofficeadmin/` for the admin.
3. Add real SMTP credentials in **Admin → Settings → SMTP** (or in `.env`). Without them PHP falls back to `mail()`, which usually does not work locally on Windows — the lead is still saved and the log is written to `storage/logs/mail.log`.

## API endpoints

| Path | Method | Purpose |
| --- | --- | --- |
| `/api/settings.php` | GET | Public services/rules and contact details |
| `/api/contact.php` | POST | Validate + save lead + send emails |
| `/api/blog.php?action=list` | GET | Published posts |
| `/api/blog.php?action=post&slug=…` | GET | One published post |
| `/api/admin/login.php` | POST | Admin session (password from DB) |
| `/api/admin/leads.php` | GET / DELETE | View or remove enquiries |
| `/api/admin/posts.php` | GET / POST / DELETE | Article CRUD |
| `/api/admin/settings.php` | GET / POST | Website settings CRUD |

Admin endpoints require the session cookie and an `X-CSRF-Token` header.

## Netlify deployment

`netlify.toml` rewrites `/api/*.php` to Node functions, so the same frontend
calls work in both environments:

- `enquiry.js` covers `GET` (settings) and `POST` (lead + mail).
- `blog.js` covers the public journal feed.

Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` and SMTP values in
Netlify's environment variables. The admin panel is PHP-only; edit posts on a
PHP host (or insert them directly into `blog_posts` if deploying to Netlify).

`schema.sql` contains the full schema and seed data.
