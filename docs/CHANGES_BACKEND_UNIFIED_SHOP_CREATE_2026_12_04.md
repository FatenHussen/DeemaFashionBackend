# Backend — Unified Shop Create

| | |
|--|--|
| **Audience** | Backend / API |
| **Date** | 4 December 2026 |
| **Repo** | `DeemaBackend` |
| **Status** | Ready after `git pull` + `php artisan migrate` |
| **Dashboard twin** | [`frontend/CHANGES_DASHBOARD_UNIFIED_SHOP_CREATE_2026_12_04.md`](./frontend/CHANGES_DASHBOARD_UNIFIED_SHOP_CREATE_2026_12_04.md) |
| **Team guide** | [`frontend/DASHBOARD_VENDOR_NO_STORE_NAME.md`](./frontend/DASHBOARD_VENDOR_NO_STORE_NAME.md) |

---

## Summary

`POST /api/admin/shops` can create **vendor + shop** in one call.  
If `vendor_id` is omitted, the service creates a vendor from owner/contract fields, then creates the shop.

| Before | After |
|--------|--------|
| Shop create required an existing `vendor_id` | `vendor_id` optional — omit → auto-create vendor |
| Owner/contract only via `/api/admin/vendors` | Same fields accepted on shop store/update |
| Vendor contract columns NOT NULL | Nullable (empty unified create allowed) |

Data model unchanged: still `vendors` + `shops`, one shop per vendor.

---

## 1) ShopService

**File:** `app/Services/Admin/ShopService.php`

| Behavior | Detail |
|----------|--------|
| `ensureVendorForShopCreate()` | Empty `vendor_id` → create vendor from owner fields → set `vendor_id` |
| Owner fields (stored on `vendors`) | `owner_name`, `owner_phone`, `commercial_register`, `contract_date`, `contract_number`, `contract_duration_months` |
| `vendor.name` seed | `owner_name` → else shop name → else `—` |
| Empty shop name | Normalized to `{ ar: '', en: '' }` (JSON NOT NULL) |
| One shop per vendor | Second shop for same `vendor_id` → **422** |
| Update | `syncVendorOwnerFields()` updates linked vendor when owner/contract sent |

---

## 2) Validation

| File | Change |
|------|--------|
| `Http/Requests/Admin/Shop/StoreRequest.php` | `vendor_id` nullable; owner/contract rules; empty/`0` `vendor_id` cleared; unique `vendor_id` on shops; unique `contract_number` on vendors |
| `Http/Requests/Admin/Shop/UpdateRequest.php` | Same owner fields; unique rules ignore current shop/vendor |
| `Http/Requests/Admin/Vendor/StoreRequest.php` | Store name optional; filled from `owner_name` when omitted; owner/contract **nullable** |
| `Http/Requests/Admin/Vendor/UpdateRequest.php` | Same nullable / name-fallback behavior |

---

## 3) Migration

**File:** `database/migrations/2026_12_04_214500_make_vendor_contract_fields_nullable.php`

Nullable on `vendors`:

- `owner_name`
- `contract_date`
- `contract_number`
- `contract_duration_months`

```bash
php artisan migrate
php artisan config:clear
```

---

## 4) Tests

**File:** `tests/Feature/AdminVendorOneShopTest.php`

| Test | Asserts |
|------|---------|
| `test_shop_create_with_owner_fields_creates_vendor` | Shop + vendor created; `owner_name` stored |
| `test_shop_create_allows_empty_optional_payload` | Empty create OK; vendor `owner_name` null |
| Existing one-shop guard | Second shop for same vendor still fails |

---

## 5) API contract (admin)

```http
POST /api/admin/shops
Authorization: Bearer {admin_token}
Content-Type: multipart/form-data
```

**Preferred — do not send `vendor_id`:**

| Field | Required | Notes |
|-------|----------|--------|
| `name[ar]` / `name[en]` | No | Store display name |
| `owner_name` | No | Owner |
| `owner_phone` | No | |
| `commercial_register` | No | |
| `contract_date` | No | |
| `contract_number` | No | Unique if sent |
| `contract_duration_months` | No | |
| Other shop fields | No | Area, services, logo, … |
| `vendor_id` | No | Legacy / link existing vendor only |

```http
PUT/PATCH /api/admin/shops/{id}
```

- Owner/contract fields update the linked vendor.
- `vendor_id` unique rule ignores the current shop.

---

## 6) Deploy

```bash
git pull
php artisan migrate
php artisan config:clear
```

---

## 7) File index

```
app/Services/Admin/ShopService.php
app/Http/Requests/Admin/Shop/StoreRequest.php
app/Http/Requests/Admin/Shop/UpdateRequest.php
app/Http/Requests/Admin/Vendor/StoreRequest.php
app/Http/Requests/Admin/Vendor/UpdateRequest.php
database/migrations/2026_12_04_214500_make_vendor_contract_fields_nullable.php
tests/Feature/AdminVendorOneShopTest.php
```

---

## 8) Out of scope

| Area | Note |
|------|------|
| Dashboard UI | See twin dashboard changelog |
| Web / Flutter create | No change — display title from `shop.name` only |
| Filament | Not updated |
| Schema shape | Still separate `vendors` + `shops` tables |

---

*Labs backend — unified shop create · 4 Dec 2026*
