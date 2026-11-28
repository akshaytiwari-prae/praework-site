// Netlify Function: unified enquiry form + public site settings.
// Mirrors public/api/contact.php and public/api/settings.php.
// Deployed entry points are wired in netlify.toml.
const mysql = require('mysql2/promise');
const nodemailer = require('nodemailer');

const json = (statusCode, body) => ({
  statusCode,
  headers: { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store' },
  body: JSON.stringify(body),
});

const clean = (v, max) => String(v ?? '').trim().slice(0, max);
const esc = (s) =>
  s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const DEFAULT_SETTINGS = {
  notification_email: 'info@praeworks.com',
  contact_email: 'info@praeworks.com',
  from_email: 'info@praeworks.com',
  from_name: 'PraeWorks Website',
  mail_subject: 'New project enquiry from {name}',
  auto_reply_enabled: '1',
  auto_reply_subject: 'Thanks for contacting PraeWorks',
  auto_reply_body: 'Hi {name},\n\nThank you for getting in touch. We will reply within 24 hours.\n\nPraeWorks\ninfo@praeworks.com',
  min_services: '3',
  services: JSON.stringify(['Brand identity', 'Ecommerce store', 'Website', 'Performance marketing', 'SEO', 'AI agents', 'SaaS product', 'White-label support', 'Others']),
  based_in: 'Jaipur, India · working internationally',
  response_time: 'Within 24 hours',
  smtp_host: '',
  smtp_port: '465',
  smtp_secure: 'ssl',
  smtp_user: '',
  smtp_pass: '',
};

async function connect() {
  return mysql.createConnection({
    host: process.env.DB_HOST,
    port: Number(process.env.DB_PORT || 3306),
    user: process.env.DB_USER,
    password: process.env.DB_PASSWORD,
    database: process.env.DB_NAME,
    ssl: process.env.DB_SSL === 'true' ? { rejectUnauthorized: false } : undefined,
    connectTimeout: 8000,
  });
}

async function loadSettings(conn) {
  const settings = { ...DEFAULT_SETTINGS };
  const [rows] = await conn.execute('SELECT setting_key, setting_value FROM website_settings');
  for (const row of rows) settings[row.setting_key] = row.setting_value;
  return settings;
}

function serviceList(settings) {
  try {
    const parsed = JSON.parse(settings.services);
    if (Array.isArray(parsed)) return parsed.map((s) => String(s).trim()).filter(Boolean);
  } catch {}
  return String(settings.services || '').split(',').map((s) => s.trim()).filter(Boolean);
}

function config(settings, dbKey, envKey, fallback = '') {
  const value = settings[dbKey];
  if (value !== undefined && value !== null && value !== '') return value;
  const env = process.env[envKey];
  return env !== undefined && env !== '' ? env : fallback;
}

function render(template, vars) {
  return String(template || '').replace(/\{(name|company|email|services)\}/g, (m, k) => vars[k] ?? m);
}

async function sendMail(settings, { to, subject, text, html, replyToEmail, replyToName }) {
  const host = config(settings, 'smtp_host', 'SMTP_HOST', '');
  if (!host) {
    console.warn('SMTP host not configured; skipping email to', to);
    return false;
  }

  const port = Number(config(settings, 'smtp_port', 'SMTP_PORT', '465'));
  const secure = String(config(settings, 'smtp_secure', 'SMTP_SECURE', port === 465 ? 'ssl' : 'tls')).toLowerCase();
  const user = config(settings, 'smtp_user', 'SMTP_USER', '');
  const pass = config(settings, 'smtp_pass', 'SMTP_PASS', '');

  const transporter = nodemailer.createTransport({
    host,
    port,
    secure: secure === 'ssl',
    requireTLS: secure === 'tls',
    auth: user ? { user, pass } : undefined,
  });

  await transporter.sendMail({
    from: `"${config(settings, 'from_name', 'MAIL_FROM_NAME', 'PraeWorks Website')}" <${config(settings, 'from_email', 'SMTP_USER', 'info@praeworks.com')}>`,
    to,
    replyTo: replyToEmail ? `"${String(replyToName || '').replace(/"/g, '')}" <${replyToEmail}>` : undefined,
    subject,
    text,
    html,
  });
  return true;
}

exports.handler = async (event) => {
  if (event.httpMethod === 'OPTIONS') return { statusCode: 204, body: '' };
  if (!['GET', 'POST'].includes(event.httpMethod)) return json(405, { ok: false, error: 'Method not allowed' });

  let conn;
  try {
    conn = await connect();
  } catch (err) {
    console.error('DB connect error:', err.message);
    return json(500, { ok: false, error: 'Database unavailable' });
  }

  try {
    const settings = await loadSettings(conn);

    if (event.httpMethod === 'GET') {
      return json(200, {
        ok: true,
        services: serviceList(settings),
        min_services: Math.max(1, parseInt(settings.min_services, 10) || 3),
        contact_email: settings.contact_email || 'info@praeworks.com',
        based_in: settings.based_in || '',
        response_time: settings.response_time || '',
      });
    }

    let data;
    try {
      data = JSON.parse(event.body || '{}');
    } catch {
      return json(400, { ok: false, error: 'Invalid request' });
    }

    // Honeypot.
    if (clean(data.website, 200) !== '') return json(200, { ok: true, message: 'Thank you! Your brief has been sent.' });

    const name = clean(data.name, 255);
    const company = clean(data.company, 255);
    const email = clean(data.email, 255);
    const projectDetails = clean(data.project_details, 5000);
    const otherService = clean(data.other_service, 255);

    const allowed = serviceList(settings);
    const otherLabel = allowed[allowed.length - 1] || 'Others';
    const rawServices = Array.isArray(data.services)
      ? data.services
      : String(data.services || '').split(',');
    const services = [...new Set(rawServices.map((s) => String(s).trim()).filter((s) => allowed.includes(s)))];
    const minServices = Math.max(1, parseInt(settings.min_services, 10) || 3);

    const errors = {};
    if (!name) errors.name = 'Please enter your name.';
    else if (name.length < 2) errors.name = 'Please enter at least 2 characters.';

    if (!email) errors.email = 'Please enter your email address.';
    else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || email.length > 255) errors.email = 'Please enter a valid email address.';

    if (services.length < minServices) errors.services = `Please choose at least ${minServices} services.`;
    if (services.includes(otherLabel) && !otherService) errors.other_service = 'Please tell us which other service you need.';

    if (!projectDetails) errors.project_details = 'Please tell us a little about the project.';
    else if (projectDetails.length < 10) errors.project_details = 'Please add a little more detail (at least 10 characters).';

    if (Object.keys(errors).length) {
      return json(422, { ok: false, error: 'Please check the highlighted fields.', errors });
    }

    const servicesText = services.join(', ');
    const [result] = await conn.execute(
      'INSERT INTO contact_leads (name, company, email, services, other_service, project_details) VALUES (?, ?, ?, ?, ?, ?)',
      [name, company || null, email, servicesText, otherService || null, projectDetails]
    );

    const to = config(settings, 'notification_email', 'MAIL_TO', 'info@praeworks.com');
    const subject = render(config(settings, 'mail_subject', 'MAIL_SUBJECT', 'New project enquiry from {name}'), { name, company, email });

    const text = [
      'New website enquiry', '',
      `Name: ${name}`, `Company: ${company || '—'}`, `Email: ${email}`,
      `Services: ${servicesText}`, `Other service: ${otherService || '—'}`,
      `Submitted: ${new Date().toISOString()}`, '', 'Project details:', projectDetails,
    ].join('\n');

    const html = `<h2>New website enquiry</h2>
      <p><b>Name:</b> ${esc(name)}<br><b>Company:</b> ${esc(company || '—')}<br>
      <b>Email:</b> ${esc(email)}<br><b>Services:</b> ${esc(servicesText)}<br>
      <b>Other:</b> ${esc(otherService || '—')}</p>
      <p style="white-space:pre-wrap">${esc(projectDetails)}</p>`;

    let mailSent = false;
    try {
      mailSent = await sendMail(settings, { to, subject, text, html, replyToEmail: email, replyToName: name });
    } catch (err) {
      console.error('Email error:', err.message);
    }

    if (String(settings.auto_reply_enabled) === '1') {
      try {
        const replySubject = render(settings.auto_reply_subject, { name, company });
        const replyText = render(settings.auto_reply_body, { name, company, services: servicesText });
        await sendMail(settings, {
          to: email,
          subject: replySubject,
          text: replyText,
          html: esc(replyText).replace(/\n/g, '<br>'),
          replyToEmail: to,
          replyToName: 'PraeWorks',
        });
      } catch (err) {
        console.error('Auto-reply error:', err.message);
      }
    }

    return json(200, {
      ok: true,
      id: result.insertId,
      mail_sent: mailSent,
      message: 'Thank you! Your brief has been sent. We will reply within one working day.',
    });
  } catch (err) {
    console.error('Enquiry error:', err.message);
    return json(500, { ok: false, error: 'Server error' });
  } finally {
    await conn.end().catch(() => {});
  }
};
