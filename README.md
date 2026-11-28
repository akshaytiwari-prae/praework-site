# PraeWorks site: database + email for the enquiry form

How it works: visitor submits the form -> `/.netlify/functions/enquiry` -> saved in MySQL + emailed to info@praeworks.com (SMTP). If the online send fails, the form falls back to the old mailto link.

## Setup
1. On your MySQL server, run `schema.sql`. Allow remote connections (Netlify has no fixed IP, so allow all hosts or use a managed MySQL).
2. Put this whole folder on Netlify (drag-and-drop does not build functions; use Git or `netlify deploy`).
3. In Netlify > Site configuration > Environment variables, add every name from `.env.example` with real values.
4. Deploy, send a test enquiry, then check the database table and your inbox.

Note: SQLite cannot be used on Netlify (no permanent disk), so MySQL is used.
