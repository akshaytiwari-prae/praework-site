// Netlify Function: saves a form enquiry to MySQL and emails it via SMTP.
const mysql = require('mysql2/promise');
const nodemailer = require('nodemailer');

const json = (statusCode, body) => ({
  statusCode,
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify(body),
});

const clean = (v, max) => String(v || '').trim().slice(0, max);
const esc = (s) =>
  s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

exports.handler = async (event) => {
  if (event.httpMethod !== 'POST') return json(405, { ok: false, error: 'Method not allowed' });

  let data;
  try {
    data = JSON.parse(event.body || '{}');
  } catch {
    return json(400, { ok: false, error: 'Invalid request' });
  }

  // Honeypot: bots fill hidden fields. Pretend success and do nothing.
  if (data.website) return json(200, { ok: true });

  const name = clean(data.name, 120);
  const company = clean(data.company, 160);
  const email = clean(data.email, 200);
  const need = clean(data.need, 400);
  const message = clean(data.message, 5000);

  if (!name || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    return json(400, { ok: false, error: 'Please enter your name and a valid email.' });
  }

  const ip = clean(event.headers['x-nf-client-connection-ip'] || event.headers['x-forwarded-for'], 64);
  let saved = false;
  let emailed = false;

  // 1) Database
  try {
    const conn = await mysql.createConnection({
      host: process.env.DB_HOST,
      port: Number(process.env.DB_PORT || 3306),
      user: process.env.DB_USER,
      password: process.env.DB_PASSWORD,
      database: process.env.DB_NAME,
      ssl: process.env.DB_SSL === 'true' ? { rejectUnauthorized: false } : undefined,
      connectTimeout: 8000,
    });
    await conn.execute(
      'INSERT INTO enquiries (name, company, email, need, message, ip) VALUES (?, ?, ?, ?, ?, ?)',
      [name, company, email, need, message, ip]
    );
    await conn.end();
    saved = true;
  } catch (err) {
    console.error('DB error:', err.message);
  }

  // 2) Email
  try {
    const transporter = nodemailer.createTransport({
      host: process.env.SMTP_HOST,
      port: Number(process.env.SMTP_PORT || 465),
      secure: Number(process.env.SMTP_PORT || 465) === 465,
      auth: { user: process.env.SMTP_USER, pass: process.env.SMTP_PASS },
    });
    const to = process.env.MAIL_TO || 'info@praeworks.com';

    await transporter.sendMail({
      from: `"PraeWorks Website" <${process.env.SMTP_USER}>`,
      to,
      replyTo: `"${name.replace(/"/g, '')}" <${email}>`,
      subject: `New enquiry from ${name}${company ? ' (' + company + ')' : ''}`,
      text: `Name: ${name}\nCompany: ${company}\nEmail: ${email}\nNeed: ${need}\n\n${message}`,
      html: `<h2>New website enquiry</h2>
        <p><b>Name:</b> ${esc(name)}<br><b>Company:</b> ${esc(company)}<br>
        <b>Email:</b> ${esc(email)}<br><b>Need:</b> ${esc(need)}</p>
        <p>${esc(message).replace(/\n/g, '<br>')}</p>`,
    });

    // Optional auto-reply to the client
    if (process.env.AUTO_REPLY === 'true') {
      await transporter.sendMail({
        from: `"PraeWorks" <${process.env.SMTP_USER}>`,
        to: email,
        subject: 'Thanks for contacting PraeWorks',
        text: `Hi ${name},\n\nThank you for getting in touch. We have received your brief and will reply within 24 hours.\n\nPraeWorks\ninfo@praeworks.com`,
      });
    }
    emailed = true;
  } catch (err) {
    console.error('Email error:', err.message);
  }

  if (saved || emailed) return json(200, { ok: true });
  return json(500, { ok: false, error: 'Server error' });
};
