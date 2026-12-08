# Dashboard — What to implement

| | |
|--|--|
| **Audience** | Deema admin dashboard only |
| **Date** | 8 December 2026 |
| **Repo** | `DeemaDashboard` |
| **API** | `DeemaBackend` — `/api/admin` + admin token |
| **Backend status** | Ready after `git pull` and `php artisan migrate` |

Two backend changes need dashboard work. Do them in this order.

1. Create a shop from one form. Do not create a vendor first.
2. Category attributes and product details follow the category tree. They are no longer root-only.

---

## 1) One form creates the shop and the vendor

A vendor still exists in the database, and one vendor still has one shop. The admin no longer fills two screens.

| Before | After |
|--------|--------|
| `/vendor/create`, then `/shop/create` with a vendor dropdown | `/shop/create` only |
| Store name on both vendor and shop | Store name only on `name.ar` / `name.en` |
| `vendor_id` required | Omit `vendor_id` on create. The API creates the vendor |

### Create

`POST /api/admin/shops` as `multipart/form-data`.

Do **not** send `vendor_id`, `0`, or an empty string.

| Field | Required | Notes |
|-------|----------|--------|
| `name[ar]` / `name[en]` | No | Store display name |
| `owner_name` | No | Saved on the vendor |
| `owner_phone` | No | Saved on the vendor |
| `commercial_register` | No | Saved on the vendor |
| `contract_date` | No | `YYYY-MM-DD` |
| `contract_number` | No | Unique when sent |
| `contract_duration_months` | No | Integer ≥ 1 |
| Shop fields (address, phones, email, area, services, logo, hours) | No | Validate format only when a value is present |
| `category_ids[]` | No | Roots the admin checked. The API expands children |

Empty strings for owner and contract fields are stored as `null`. A blank payload is valid.

The vendor display name is filled by the API: `owner_name`, otherwise the shop name, otherwise `—`. Do not add a second store-name field.

### Edit

`PUT /api/admin/shops/{id}`

- Load owner and contract from `shop.vendor` on `GET /api/admin/shops/{id}`.
- Send the existing `vendor_id` plus any owner/contract fields that changed. The API writes them onto that vendor.
- Keep the store name on `name.ar` / `name.en` only.
- Bind the category tree from `category_ids` (root ids). Do not rebuild the selection from the expanded `categories` list.

`/vendor/update/:id` can stay for contract edits. New vendors are created only through the shop form.

### Files

| File | Do this |
|------|---------|
| `src/pages/dashboard/vendor/view/shop/Create.tsx` | Remove the vendor dropdown on create. Add owner and contract fields. On edit, hydrate them from `shop.vendor`. |
| `src/pages/dashboard/vendor/api/shop.services.ts` | `buildFormDataPayload` always appends `vendor_id`. Append it only when it is a number greater than 0. Append owner and contract fields when they are in the form. |
| `src/pages/dashboard/vendor/validation/shop.validation.ts` | `vendor_id` is required today (`min(1)`). Make it optional. Owner and contract fields are optional. |
| `src/pages/dashboard/vendor/types/shop.types.ts` | Create payload: `vendor_id` optional; add the six owner/contract fields. |
| `src/routes/sections/dashboard.tsx` | `/vendor/create` redirects to `/shop/create`. |
| `src/pages/dashboard/vendor/view/vendor/Index.tsx` | Create button goes to `/shop/create` (`createPath` is `/vendor/create` today). |
| `src/layouts/nav-config-dashboard.tsx` | Remove the sidebar item that opens vendor **create**. Keep vendor users, packages, and accounting. |

### Checklist

- [ ] Create shop succeeds with no `vendor_id`
- [ ] Create shop succeeds with owner and contract filled
- [ ] Create shop succeeds with those fields left blank
- [ ] Duplicate `contract_number` shows the API validation error
- [ ] Edit loads `vendor.owner_name` and the contract, and saving updates that vendor
- [ ] A second shop for the same vendor shows the one-shop error
- [ ] Store title on lists and the website stays `shop.name`, not `vendor.name`

---

## 2) Category attributes — any level, cumulative

An attribute (color, size, weight) may be saved on a root **or** a subcategory. The API no longer returns 422 for a subcategory id.

For a given `category_id`, the list is:

- attributes saved on that category
- attributes saved on every ancestor
- attributes saved on every descendant

A sibling branch does not see them.

```
Food                 ← Weight. Also shows Color, Size, and Storage from its branches
 └─ Clothes          ← Color + Size. Also shows Weight. Does not show Storage
     └─ T-shirt      → Weight + Color + Size
 └─ Electronics      ← Storage. Also shows Weight. Does not show Color or Size
```

`category_id` in the response is where the attribute was saved. `root_category_id` is the tree root for display only. Do not cache the attribute list by `root_category_id`.

### Attribute screen

Today `src/pages/dashboard/categories/view/attributes/Create.tsx` loads roots only (`rootCategoryFetcher`) and blocks submit with `attributeMustBeOnRoot` when the category is not a root.

| Do this | Detail |
|---------|--------|
| Category picker | All levels, not roots only |
| Remove | The `isRootCategory` toast and the root-only fetcher |
| Submit | `POST /api/admin/category-attributes` with the chosen `category_id` |
| List | `GET /api/admin/category-attributes?category_id={selectedId}` |
| Value edit | Keep sending `values[i][id]` — [`DASHBOARD_CATEGORY_ATTRIBUTE_VALUE_IDS.md`](./DASHBOARD_CATEGORY_ATTRIBUTE_VALUE_IDS.md) |
| Types | `src/pages/dashboard/categories/types/category-attribute.types.ts` still says `category_id` is always the root. Update that comment. `category_id` is the save location; `root_category_id` is the root. |

Also drop the root-only filter in `src/pages/dashboard/categories/view/attributes/Index.tsx` if the list is meant to show attributes for the selected node, including ones inherited from parents and children.

### Product form

Attributes must be loaded for the **selected** category, not the level-1 root.

| File | Today | Change |
|------|--------|--------|
| `src/pages/dashboard/products/view/product/Create.tsx` | `useFetchCategoryAttributes({ category_id: mainCategoryId })` | Pass `categoryId` (deepest selected level). Refetch when that id changes. |
| `src/pages/dashboard/products/view/product/Details.tsx` | Resolves `useRootCategoryId`, then fetches with that root | Fetch with the product’s `category_id`. Remove the root lookup for this list. |

When the selected category changes, clear variants that were built from the previous attribute set (the form already clears variants when the **main** category changes; do the same when the effective category changes and the attribute set would differ).

Build variant options from the returned attributes. Persist attribute **value ids**, not names.

### Product details

Details use the same tree.

```http
GET /api/admin/category-details?category_id={selectedCategoryId}
```

`Create.tsx` already calls this with `categoryId`. Keep that. After the backend change, the response includes details from the category, its ancestors, and its descendants. Refetch when `categoryId` changes (the query key already includes it).

A detail saved on a branch shows on its children and on the categories above it. A sibling does not see it. Empty list means that path has no details.

### Helper text

- Saving an attribute or a detail on a category shares it with every child under it and with the categories above it.
- A sibling category does not receive it.
- The product’s category is where the product lives. The options are the cumulative set for that id.

### Checklist

- [ ] Attribute create accepts a subcategory and the row is stored on that id
- [ ] Attribute list for T-shirt includes Weight (ancestor) and Color (parent or self)
- [ ] Clothes does not show Storage from Electronics
- [ ] Product create refetches attributes when the category level changes
- [ ] Product edit uses the product category id, not the root id
- [ ] Product details dropdown follows the same category id
- [ ] Renaming a value still sends `values[i][id]`

---

## Out of scope

| Item | Why |
|------|-----|
| Hiding the whole Vendors area, including users and accounting | Only **create vendor** moves to the shop form |
| Copying attribute rows onto every child category | The API resolves them. Do not duplicate rows in the UI |
| A subcategory that replaces the parent attribute set | Not supported. The set is always cumulative |
| Web and Flutter screens | They read `shop.name` and the category attribute endpoint. No dashboard work |

---

*Deema dashboard implementation brief · 8 December 2026*
