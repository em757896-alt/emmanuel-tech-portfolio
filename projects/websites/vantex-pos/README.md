# VANTEX POS & Inventory Management System

**A cloud-hosted retail operations application by Elevate Media Productions.**

This folder contains the VANTEX POS application (pos/) and archived legacy student-management files retained for traceability.

## VANTEX POS (active)

- Location: pos/
- Stack: PHP 8.1+ (PDO), MySQL/MariaDB, HTML/CSS/vanilla JS (InfinityFree-compatible, no Node server required)
- Features: role-based staff access, product/catalogue management, stock movements, POS checkout with server-side transaction/stock validation, receipts, purchase receiving, reports, settings, audit logs.

## Quick install (InfinityFree / shared PHP hosting)
1. Create a new empty MySQL database.
2. Import pos/schema.sql into the empty database (fresh install). For an existing VANTEX DB, run pos/migration_vantex_upgrade.sql instead.
3. Copy db.example.php to db.php (one level above pos/) and fill real DB credentials. Never commit db.php.
4. Upload the folder contents so index.php and pos/ are web-accessible.
5. Open /pos/setup.php once, create the first admin (12+ char password), then delete setup.php.
6. Sign in at /pos/index.php?page=login over HTTPS.

## Security notes
- Uses PDO prepared statements, password_hash, CSRF tokens, server-side role checks, secure session settings, login throttling.
- Do not load real customer/payment-card data into a demo/free-hosting deployment.
- Card/mobile money fields record payment method/reference only; no real payment processor/card storage is implemented.

## Legacy
Legacy student-management source/screenshots remain in this folder for history and are not the active application.