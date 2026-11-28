-- PraeWorks database schema.
-- Run once against MySQL (phpMyAdmin > SQL tab, or `php database/migrate.php`).
-- Safe to re-run: every statement is idempotent.

CREATE DATABASE IF NOT EXISTS praeworks CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE praeworks;

-- ---------------------------------------------------------------------------
-- Website settings (mail recipients, form rules, blog/admin configuration).
-- Everything the site needs to change without a deploy lives here.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS website_settings (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  setting_key   VARCHAR(100) NOT NULL UNIQUE,
  setting_value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Contact form submissions.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS contact_leads (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  name            VARCHAR(255) NOT NULL,
  company         VARCHAR(255) DEFAULT NULL,
  email           VARCHAR(255) NOT NULL,
  services        TEXT NOT NULL,
  other_service   VARCHAR(255) DEFAULT NULL,
  project_details TEXT NOT NULL,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_leads_created (created_at),
  INDEX idx_leads_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Blog posts. Content is HTML authored in the admin panel.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS blog_posts (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  slug             VARCHAR(200) NOT NULL UNIQUE,
  title            VARCHAR(255) NOT NULL,
  category         VARCHAR(120) NOT NULL DEFAULT '',
  excerpt          TEXT,
  content          MEDIUMTEXT NOT NULL,
  cover_image      VARCHAR(500) DEFAULT NULL,
  meta_title       VARCHAR(255) DEFAULT NULL,
  meta_description VARCHAR(320) DEFAULT NULL,
  status           ENUM('draft','published') NOT NULL DEFAULT 'draft',
  published_at     DATETIME DEFAULT NULL,
  created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_blog_status (status, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Default settings. INSERT IGNORE keeps any values already customised.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO website_settings (setting_key, setting_value) VALUES
  ('notification_email',  'info@praeworks.com'),
  ('contact_email',       'info@praeworks.com'),
  ('from_email',          'info@praeworks.com'),
  ('from_name',           'PraeWorks Website'),
  ('mail_subject',        'New project enquiry from {name}'),
  ('auto_reply_enabled',  '1'),
  ('auto_reply_subject',  'Thanks for contacting PraeWorks'),
  ('auto_reply_body',     'Hi {name},\r\n\r\nThank you for getting in touch. We have received your brief and will reply within 24 hours.\r\n\r\nPraeWorks\r\ninfo@praeworks.com'),
  ('min_services',        '3'),
  ('services',            '["Brand identity","Ecommerce store","Website","Performance marketing","SEO","AI agents","SaaS product","White-label support","Others"]'),
  ('based_in',            'Jaipur, India · working internationally'),
  ('response_time',       'Within 24 hours'),
  ('smtp_host',           ''),
  ('smtp_port',           '465'),
  ('smtp_secure',         'ssl'),
  ('smtp_user',           ''),
  ('smtp_pass',           ''),
  -- Default admin password is "praeworks". Change it in Admin > Settings.
  ('admin_password_hash', '$2y$12$TbgQ4c657dJ7CEGSHTVjW.SJaN8CwnEQ94l5TCaIjo2F1tdypbHU.');

-- ---------------------------------------------------------------------------
-- Seed the existing journal article so /blog keeps its content.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO blog_posts
  (slug, title, category, excerpt, content, meta_title, meta_description, status, published_at)
VALUES (
  'shopify-product-page-conversion',
  'How We Lifted a Shopify Store''s Conversion Rate from 0.34% to 1.14%',
  'Shopify · Conversion rate optimisation',
  'Four product page changes, with the numbers behind them.',
  '<p>Most Shopify stores don''t have a traffic problem first. They have a product page problem. This is what we changed on one ecommerce store, why each change mattered, and what you can copy for your own.</p>\n<div class="res"><div><b>+235%</b><span>Conversion rate (0.34% → 1.14%)</span></div><div><b>+171%</b><span>Orders</span></div><div><b>+252%</b><span>Gross sales</span></div></div>\n<p class="meta">Source: the store''s own Shopify analytics, all channels. Jun–Jul 2026 vs Aug–Sep 2026, 61 days each. One store; your results will vary.</p>\n<h2>The starting point</h2>\n<p>The store sold nine products. Shoppers had to guess about sizing and payment options, and the product page layout changed from one item to the next. Visitors arrived, hesitated and left.</p>\n<h2>1. Make every colour its own product</h2>\n<p>Colours had been hidden inside variant dropdowns. We turned each colour into its own product, growing the catalogue from 9 to 28 without a single new style. Each colour now has its own URL, images and title, which gives search engines more pages to index and gives ads a precise page to land on.</p>\n<h2>2. Answer the sizing question before it''s asked</h2>\n<p>We added a size chart to the product page. Fewer unanswered questions means fewer abandoned carts, and fewer returns for the wrong fit.</p>\n<h2>3. Show payment options next to the button</h2>\n<p>Payment snippets sit beside the price and add to cart button, so shoppers see flexible payment options at the moment they decide.</p>\n<h2>4. Use one layout everywhere</h2>\n<p>Image, price, options, add to cart: the same order on every product. Consistency lets returning shoppers move faster, and it makes the catalogue feel trustworthy.</p>\n<h2>A quick checklist for your store</h2>\n<ul><li>Does each colour or style have its own indexable product page?</li><li>Can a shopper find sizing information without leaving the page?</li><li>Are payment options visible before they reach checkout?</li><li>Is the product page layout identical across the catalogue?</li></ul>',
  'Shopify Product Page Optimisation: 0.34% to 1.14% Conversion',
  'Four Shopify product page changes (variant split, size chart, payment snippets, consistent layout) that lifted one store''s conversion rate by 235%.',
  'published',
  '2026-11-27 09:00:00'
);
