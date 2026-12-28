# Anishop — PHP fashion shop

A lightweight PHP + MySQL shop for fashion items with an admin dashboard, photo management, and customer requests by email and WhatsApp.

## Features

- Product catalogue with categories, variants, prices, stock and featured items
- Admin dashboard for items, categories, variants, photos, requests, settings and password changes
- Photo management: multi-upload, previews, replace/delete, main photo, ordering, category and banner images
- Customer bag and request flow with email notification via Gmail SMTP and a WhatsApp link
- Mobile-friendly storefront with no framework dependencies

## Demo

`database.sql` includes a demo catalogue — wigs, dresses, heels, bags, cosmetics and accessories — using placeholder images only. It contains no real customers, orders or private photos.

## Tech stack

- PHP 8+
- MySQL / MySQLi with prepared statements
- Plain CSS and JavaScript
- Apache `.htaccess` protection for config, SQL and uploads

## Setup with XAMPP

1. Copy `config.example.php` to `config.php`.
2. Edit `config.php`: set your database name/user/password and optional Gmail/WhatsApp values.
3. Create a MySQL database (for example `shop`) in phpMyAdmin.
4. Import `database.sql`.
5. Open the site, for example `http://localhost/shopp/`.
6. Open `/admin.php`; the first visit creates the admin account.

## Free hosting example: InfinityFree

1. Upload the project files, then edit `config.php` on the server with your hosting database values.
2. Import `database.sql` in the host's phpMyAdmin.
3. Set PHP to 8.1 or 8.2 and make sure `uploads/` is writable.
4. Gmail SMTP uses port `587`; some free hosts block outbound SMTP, so test email after publishing.

## Configuration

Never commit `config.php`. It is ignored by Git. Use `config.example.php` as the public template and keep real passwords, tokens and customer data out of the repository.

## License

MIT — see `LICENSE`.
