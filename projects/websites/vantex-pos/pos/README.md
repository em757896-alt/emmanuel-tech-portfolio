# VANTEX POS

Modern PHP/MySQL point-of-sale and inventory system (InfinityFree-compatible).

## What's included
- Secure auth (admin/manager/cashier), CSRF, prepared statements, password hashing, login throttling
- Dashboard with date-filtered sales/profit/inventory metrics and chart
- POS checkout with cart, discount, tax, payment methods (cash/card/mobile money/bank transfer), reference/note, server-side stock validation, DB transaction
- Products, categories, stock adjustments with movement ledger
- Customers and suppliers
- Purchase receiving (stock-in)
- Sales history, printable receipts, sale void with stock restoration
- Expenses, basic reports, settings (store/currency/tax/receipt footer), staff management
- SQL: schema.sql (fresh install) and migration_vantex_upgrade.sql (existing DB upgrade)

## Install (fresh)
1. Create empty MySQL database.
2. Import schema.sql.
3. Copy ../db.example.php to ../db.php and set DB credentials.
4. Upload project to PHP hosting.
5. Open setup.php once, create admin (12+ char password), then delete setup.php.

## Upgrade existing install
1. Backup DB.
2. Run migration_vantex_upgrade.sql on the existing DB.
3. Replace app files.

## Notes
- No Node/Composer/runtime build required on server.
- Payment integrations (M-Pesa/card/KRA eTIMS) are not live-connected; references can be recorded. Configure real integrations server-side only.
- Designed for demo/small-business use; validate on real hosting before production.
