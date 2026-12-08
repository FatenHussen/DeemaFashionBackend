# Dashboard — Unified Shop Create

| | |
|--|--|
| **Audience** | Admin dashboard engineers only |
| **Date** | 4 December 2026 |
| **Repo** | `labs-admin-dashboard` |
| **API** | `DeemaBackend` after migrate — [`../CHANGES_BACKEND_UNIFIED_SHOP_CREATE_2026_12_04.md`](../CHANGES_BACKEND_UNIFIED_SHOP_CREATE_2026_12_04.md) |
| **How-to guide** | [`DASHBOARD_VENDOR_NO_STORE_NAME.md`](./DASHBOARD_VENDOR_NO_STORE_NAME.md) |
| **Related** | One shop per vendor [`DASHBOARD_NO_SHOP_BRANCHES.md`](./DASHBOARD_NO_SHOP_BRANCHES.md) |

---

## Summary

Admins no longer create a **vendor** then a **shop**.  
One screen — **Create Shop** (`/shop/create`) — collects store name, owner, and contract.  
Submit calls `POST /api/admin/shops` **without** `vendor_id`; the backend creates both.

| Before | After |
|--------|--------|
| `/vendor/create` then `/shop/create` + pick vendor | **Single form** `/shop/create` |
| Store name on vendor and shop | Store name **only** on `shop.name` (`name.ar` / `name.en`) |
| Vendor dropdown required on create | No vendor select on create |
| Sidebar «Vendors» for create | Create from **Shops** only |

---

## 1) Create Shop — unified form

**File:** `src/pages/dashboard/vendor/view/shop/Create.tsx`

| Change | Detail |
|--------|--------|
| Removed vendor picker | No infinite-select / dropdown for `vendor_id` on **create** |
| Added owner & contract block | `owner_name`, `owner_phone`, `commercial_register`, `contract_date`, `contract_number`, `contract_duration_months` |
| Store name | Still `name.ar` / `name.en` on the shop only |
| Create submit | Does **not** send `vendor_id`; sends owner/contract with shop fields |
| Edit submit | Sends existing `vendor_id` + owner/contract if changed; loads owner from nested `vendor` |
| Helper copy | Notice that one form creates shop + vendor |

---

## 2) API payload builder

**File:** `src/pages/dashboard/vendor/api/shop.services.ts`

- Appends `vendor_id` only when present and `> 0` (edit / legacy).
- Appends owner/contract fields when provided.
- Create path relies on backend to allocate the vendor.

---

## 3) Types & validation

| File | Change |
|------|--------|
| `types/shop.types.ts` | `vendor_id` optional; owner/contract on create/update payload |
| `validation/shop.validation.ts` | `vendor_id` optional; owner/contract optional |
| `validation/vendor.validation.ts` | Store-name optional; owner/contract optional (edit / legacy) |
| `types/vendor.types.ts` | Display store name lives on shop; API may fill `vendor.name` from `owner_name` |

---

## 4) Routing & navigation

| File | Change |
|------|--------|
| `src/routes/sections/dashboard.tsx` | `/vendor/create` → `<Navigate to="/shop/create" replace />` |
| `src/layouts/nav-config-dashboard.tsx` | Removed sidebar «Vendors» / البائعين; create under **Shops** |
| `src/pages/dashboard/vendor/view/vendor/Index.tsx` | Create button → `/shop/create` |
| `src/pages/dashboard/vendor/view/vendor/Create.tsx` | Edit-only owner/contract kept; create redirected by route |

---

## 5) i18n

**Files:** `src/locales/ar.json` · `src/locales/en.json`

Added:

- `shopUnifiedCreateHelper`
- `shopUnifiedCreateNotice`
- `shopOwnerSectionTitle`

---

## 6) API dependency (what dash must send)

```http
POST /api/admin/shops
```

Do **not** send `vendor_id` on create. Send store + owner/contract:

```js
await api.post('/api/admin/shops', formDataWith({
  'name[ar]': storeNameAr,
  'name[en]': storeNameEn,
  owner_name: ownerName,
  owner_phone: ownerPhone,
  contract_date: contractDate,
  contract_number: contractNumber,
  contract_duration_months: 12,
  // … no vendor_id
}));
```

Edit:

```http
PUT/PATCH /api/admin/shops/{id}
```

Send existing `vendor_id` + owner/contract if changed.

Full backend detail: [`../CHANGES_BACKEND_UNIFIED_SHOP_CREATE_2026_12_04.md`](../CHANGES_BACKEND_UNIFIED_SHOP_CREATE_2026_12_04.md).

---

## 7) Deploy

```bash
git pull
# rebuild / redeploy admin app as usual
```

Backend must already have migrated (`php artisan migrate`).

---

## 8) Acceptance checklist

- [ ] `/shop/create` shows store name + owner + contract — no vendor select
- [ ] `POST /api/admin/shops` succeeds **without** `vendor_id`
- [ ] `/vendor/create` redirects to `/shop/create`
- [ ] Vendors list “Create” opens `/shop/create`
- [ ] Shop edit loads owner from `vendor` and can update it
- [ ] Sidebar has no separate «Vendors» create entry

---

## 9) File index

```
src/pages/dashboard/vendor/view/shop/Create.tsx
src/pages/dashboard/vendor/api/shop.services.ts
src/pages/dashboard/vendor/types/shop.types.ts
src/pages/dashboard/vendor/validation/shop.validation.ts
src/pages/dashboard/vendor/view/vendor/Create.tsx
src/pages/dashboard/vendor/view/vendor/Index.tsx
src/pages/dashboard/vendor/validation/vendor.validation.ts
src/pages/dashboard/vendor/types/vendor.types.ts
src/routes/sections/dashboard.tsx
src/layouts/nav-config-dashboard.tsx
src/locales/ar.json
src/locales/en.json
```

---

*Labs dashboard — unified shop create · 4 Dec 2026*
