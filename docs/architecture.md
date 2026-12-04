# Architecture

- `tenants`: hotel/company account boundary.
- `users`: platform superadmin or tenant owner/manager/staff.
- `room_types`: sellable room category and base nightly price.
- `rooms`: physical inventory and encrypted access credentials.
- `customers`: tenant-scoped guest records.
- `bookings`: date range, booking state, payment state.
- `payments`: provider transaction reference and verified payment result.
- `tenant_settings`: per-hotel integration and branding settings.
- `notification_logs`: delivery audit trail.

All tenant-owned queries must include `tenant_id`. Never trust a `tenant_id` from the browser for staff operations; derive it from the authenticated session. Public booking endpoints may accept a tenant identifier only after resolving a public hotel slug and validating that room type belongs to that tenant.

Recommended next implementation milestone: introduce a nightly inventory table (`room_inventory(tenant_id, room_type_id, stay_date, available_count, price)`) and reserve inventory atomically for each night. Assign a physical room only after payment, then schedule check-in credentials for the approved arrival window.
