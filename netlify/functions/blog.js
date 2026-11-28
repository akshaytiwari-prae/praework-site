// Netlify Function: public blog feed (mirrors public/api/blog.php).
const mysql = require('mysql2/promise');

const json = (statusCode, body) => ({
  statusCode,
  headers: { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'public, max-age=60' },
  body: JSON.stringify(body),
});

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

exports.handler = async (event) => {
  if (event.httpMethod === 'OPTIONS') return { statusCode: 204, body: '' };
  if (event.httpMethod !== 'GET') return json(405, { ok: false, error: 'Method not allowed' });

  let conn;
  try {
    conn = await connect();
    const action = event.queryStringParameters?.action || 'list';

    if (action === 'post') {
      const slug = String(event.queryStringParameters?.slug || '').trim();
      if (!slug) return json(400, { ok: false, error: 'Missing slug' });

      const [rows] = await conn.execute(
        `SELECT id, slug, title, category, excerpt, content, cover_image, meta_title, meta_description, published_at
         FROM blog_posts WHERE slug = ? AND status = 'published' LIMIT 1`,
        [slug]
      );
      if (!rows.length) return json(404, { ok: false, error: 'Article not found' });
      return json(200, { ok: true, post: rows[0] });
    }

    const limit = Math.max(1, Math.min(50, parseInt(event.queryStringParameters?.limit, 10) || 24));
    const [rows] = await conn.execute(
      `SELECT id, slug, title, category, excerpt, cover_image, published_at
       FROM blog_posts WHERE status = 'published'
       ORDER BY COALESCE(published_at, created_at) DESC LIMIT ${limit}`
    );
    return json(200, { ok: true, posts: rows });
  } catch (err) {
    console.error('Blog error:', err.message);
    return json(500, { ok: false, error: 'Could not load articles' });
  } finally {
    if (conn) await conn.end().catch(() => {});
  }
};
