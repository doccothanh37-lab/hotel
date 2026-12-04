# Hotel SaaS – PHP / MySQL multi-hotel booking platform

PHP 8.1+ / MySQL 8 / PDO. Multi-tenant booking system with separate bank, MoMo and Zalo settings per hotel.

## What is included in v2.2

- Multi-hotel tenants, isolated room types, rooms, customers, bookings and payments.
- Superadmin platform account; each hotel has owner/manager/staff accounts.
- Public hotel pages, booking form, VietQR bank transfer QR and MoMo checkout.
- Vietcombank personal-account flow: tenant-specific VietQR QR, unique transfer reference, manual staff reconciliation, audit history and no fake bank webhook confirmation.
- Per-tenant MoMo merchant credentials, encrypted access/secret keys, tenant-aware IPN lookup and HMAC-SHA256 verification.
- Per-tenant Zalo OA token/API settings, encrypted access token, consent/UID checks, booking confirmation and check-in notifications.
- CLI retry task for paid booking confirmation messages and check-in messages; duplicate successful sends are suppressed.
- AES-256-GCM encryption for secrets, CSRF protection, PDO prepared statements and tenant-scoped reconciliation routes.

## Important payment behavior

### Vietcombank personal account

The selected option is **manual reconciliation**. VietQR generates a transfer QR with amount and unique order content; it does not confirm money received. Staff must verify the credit transaction in Vietcombank and then confirm it at `/admin/payments`. The action checks exact amount, prevents duplicate bank transaction IDs and stores the verifier, bank reference, transfer time and note in `payment_reconciliations`.

There is no direct VCB personal-account API or automatic VCB webhook in this configuration. Do not enable the legacy OneQR/SePay adapter for a personal account.

Vietcombank's VietQR bank identifier is configured as `970436`. Each tenant stores its own account number and account holder name. The global sample bank values are not used as a fallback, to prevent different hotels from unintentionally receiving money into the same account.

### MoMo

Each hotel stores its own merchant credentials under `tenant_settings`. Access Key and Secret Key are encrypted with `app.key`. The shared IPN endpoint first finds the payment by `orderId`, resolves its tenant, and verifies the signature using that tenant's credentials. A hotel must have its own MoMo merchant credentials if settlement is intended to be independent. Sandbox must be tested before production.

### Zalo OA

Each hotel stores its own OA ID, access token and API URL. Tokens are encrypted. Messages are only attempted when the booking has a Zalo OA UID and a recorded consent timestamp. A phone number is not an OA UID. The current adapter uses OA Customer Service text messaging; actual delivery depends on Zalo's current permissions, customer interaction window and approved message category/template. Proactive transactional delivery may require an approved ZBS template integration; this code does not claim that plain-text CS messages can bypass those rules.

## Install / upgrade

1. Requirements: PHP 8.1+, MySQL 8+, `pdo_mysql`, `openssl`, `curl`, `mbstring`, HTTPS.
2. New installation: import `database/schema.sql`.
3. Existing v2.1 installation: back up database and files, then run once:

   ```bash
   mysql -u USER -p hotel_saas < database/migration-004-tenant-payments.sql
   ```

4. Copy `config/config.example.php` to `config/config.php`. Configure database, `app.url`, and a random `app.key`:

   ```bash
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

5. Create platform superadmin:

   ```bash
   php bin-create-admin.php "System Admin" admin@example.com 'STRONG_PASSWORD' superadmin
   ```

6. Create a tenant owner after creating a hotel. Replace `TENANT_ID` with the actual ID:

   ```bash
   php bin-create-admin.php "Hotel Owner" owner@example.com 'STRONG_PASSWORD' TENANT_ID
   ```

7. Set the web document root to `public/`. Never expose `config/`, `storage/`, `database/`, or CLI scripts.
8. Hotel owner/manager logs in and configures their own payment and Zalo details at `/admin/payment-settings`.
9. Set each hotel's Vietcombank account number and account holder name; enable QR. Each hotel receives its own QR and order reference.
10. Enter each hotel's MoMo merchant credentials in Sandbox. Register the common IPN callback with each merchant: `https://YOUR-DOMAIN/webhook-momo.php`. Test with each merchant before switching that tenant to Production.
11. Configure each hotel's Zalo OA, current access token and valid messaging permissions. Capture the customer's real OA UID through an approved OA interaction/login flow; store consent only when the customer agrees.
12. Configure the check-in/notification retry cron:

   ```cron
   */15 * * * * /usr/bin/php /ABSOLUTE/PATH/hotel-saas/bin-send-checkins.php >> /ABSOLUTE/PATH/hotel-saas/storage/logs/checkins.log 2>&1
   ```

## Main URLs

- `/` – hotel directory
- `/h/{slug}` – hotel public page
- `/book/{slug}/{room_type_id}` – booking form
- `/payment/{booking_code}` – checkout page
- `/login` – admin login
- `/admin` – hotel dashboard / platform dashboard
- `/admin/rooms`, `/admin/bookings` – room and booking operations
- `/admin/payment-settings` – tenant-specific bank, MoMo and Zalo settings
- `/admin/payments` – payment list and manual bank reconciliation
- `/admin/notifications` – Zalo delivery log
- `/admin/integrations` – tenant integration status
- `/webhook-momo.php` – shared MoMo IPN endpoint, tenant-aware verification

## Validation

Run syntax checks:

```bash
find . -name '*.php' -print0 | xargs -0 -n1 php -l
```

The code can be syntax-checked locally. Live payment and Zalo delivery still require real merchant/OA credentials, network access, valid templates/permissions and end-to-end tests. This package does not assert that a real transaction has been made.

Detailed setup: `docs/payment-workflow-v2.2.md`.

## Legacy bank webhook routes

`/webhook-bank.php`, `/webhook-vietqr.php` and `/webhook-vietcombank.php` return HTTP 410 in this v2.2 personal-Vietcombank configuration. They are intentionally disabled so an old generic adapter or OneQR integration cannot falsely imply automatic confirmation for a personal VCB account.
