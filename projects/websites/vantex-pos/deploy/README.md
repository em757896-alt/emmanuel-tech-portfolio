Move this file in GitHub web UI to activate deployment (this token cannot write .github/workflows):
- projects/websites/vantex-pos/deploy/vantex-pos-deploy.yml -> .github/workflows/vantex-pos-deploy.yml

Required GitHub repo secrets (Settings > Secrets and variables > Actions):
- FTP_SERVER
- FTP_USERNAME
- FTP_PASSWORD
- FTP_SERVER_DIR (example: htdocs/)
- VANTEX_POS_URL (optional)

Notes:
- db.php is never committed/deployed by workflow.
- Import pos/schema.sql on a fresh DB, or pos/fix_partial_import.sql / pos/migration_vantex_upgrade.sql as needed.
