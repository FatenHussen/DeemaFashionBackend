# Backend — Category Attribute Inheritance

| | |
|--|--|
| **Audience** | Backend / API |
| **Date** | 6 December 2026 |
| **Repo** | `DeemaBackend` |
| **Status** | Applied in DeemaBackend |
| **Model** | **Downward** — a category sees attributes on itself and every ancestor. Children inherit. Parents do not see a branch’s own attributes |
| **Dashboard twin** | [`frontend/DASHBOARD_CATEGORY_ATTRIBUTE_INHERITANCE.md`](./frontend/DASHBOARD_CATEGORY_ATTRIBUTE_INHERITANCE.md) |
| **Website twin** | [`frontend/WEB_CATEGORY_ATTRIBUTE_INHERITANCE.md`](./frontend/WEB_CATEGORY_ATTRIBUTE_INHERITANCE.md) |
| **Test** | `tests/Feature/CategoryAttributeInheritanceTest.php` |

---

## Summary

Category attributes (Color, Size, Weight, …) may be **attached to any category** in the tree — root or subcategory.

| Rule | Behavior |
|------|----------|
| Attach | `POST /api/admin/category-attributes` with any valid `category_id` (not root-only) |
| Inherit down | Attribute applies to that category **and every descendant** under it |
| Inherit up | Categories above the save point do **not** see it |
| Resolve | For a given `category_id`, the API returns attributes on **self + ancestors** |
| Siblings | An attribute on branch A does **not** appear on sibling branch B |

There is **no** 422 “attributes only on main category” anymore. Older docs / chat that say root-only are obsolete.

```
Food (root)          ← Weight
 ├─ Clothes          ← Color, Size
 │   └─ T-shirt      → Weight + Color + Size
 └─ Electronics      ← Storage
     └─ Phones       → Weight + Storage

Food does not resolve Color, Size, or Storage (those sit on its branches).
Clothes does not see Storage. Electronics does not see Color or Size.
```

---

## 1) Core helpers

| Location | Role |
|----------|------|
| `Category::inheritanceSourceIds($id)` | Self + ancestors (attributes and details). Children inherit by reading their ancestors |
| `Category::resolveAncestorIdsIncludingSelf($id)` | Self first → … → root last |
| `Category::resolveRootId($id)` | Tree root id (for `root_category_id` in responses) |
| `Category::inheritedAttributes()` | `CategoryAttribute` where `category_id` ∈ `inheritanceSourceIds` |
| `CategoryDetail::scopeForCategoryTree` | Same id set for product details |
| `CategoryAttribute::scopeForCategoryTree($query, $categoryId)` | Same filter for list/query |

Depth guard: `Category::MAX_TREE_DEPTH` (6 = root + 5 nested levels).

---

## 2) Admin API

### Create / update

| Method | Path | Notes |
|--------|------|--------|
| `POST` | `/api/admin/category-attributes` | `category_id` required, `exists:categories,id` — **any** level |
| `PUT` | `/api/admin/category-attributes/{id}` | May move/keep `category_id` per UpdateRequest |
| `GET` | `/api/admin/category-attributes?category_id={id}` | Filtered via `forCategoryTree` → **self + ancestors** |

Validation (`StoreRequest`): no `isRoot()` check. Subcategory ids are accepted (covered by `CategoryAttributeInheritanceTest`).

Persisted row: `category_attributes.category_id` = the category where the attribute was **defined**. Descendants do not get copied rows.

### Response shape (admin resources)

```json
{
  "id": 10,
  "category_id": 5,
  "root_category_id": 1,
  "name": { "ar": "اللون", "en": "Color" },
  "type": "color",
  "values": [{ "id": 31, "name": { "ar": "أحمر", "en": "Red" }, "hex": "#…" }],
  "is_active": true
}
```

| Field | Meaning |
|-------|---------|
| `category_id` | Where the attribute is stored |
| `root_category_id` | Root of that category’s tree (metadata only — **do not** use alone for caching the full set) |

---

## 3) Product details (تفاصيل المنتج)

Same tree as attributes. A detail is stored on one category and resolved at read time.

`GET /api/admin/category-details?category_id={id}` returns details defined on that category and its ancestors. A detail saved on a branch is visible to its children, not to the categories above it. A sibling branch is not included.

Refetch when the selected category changes. Do not cache the list by the root id alone.

## 4) User API

```http
GET /api/user/categories/{categoryId}/attributes
```

Uses the same `forCategoryTree` resolution (self + ancestors). Empty array = no attributes on that node (not an error).

Product variants still store **value IDs** (`attributes_values_ids`). Renaming a value keeps the same id — see value-ID docs.

---

## 5) What is *not* supported

| Wanted | Supported? |
|--------|------------|
| Downward union (own + ancestors) | **Yes — current model** |
| Parents also see attributes saved on descendants | No |
| Replace ancestors (subcategory-only set, hide parent attrs) | No |
| “Nearest ancestor with attrs only” without merge | No |
| Duplicate attribute rows onto every child | No — resolve at read time |

If product later needs replace/nearest-only, that is a new design + migration of filters/SKUs — out of scope here.

---

## 6) File index

```
app/Models/Category.php
app/Models/CategoryAttribute.php
app/Models/CategoryDetail.php
app/Services/Admin/CategoryAttributeService.php
app/Services/Admin/CategoryDetailService.php
app/Http/Requests/Admin/Category/CategoryAttribute/StoreRequest.php
app/Http/Requests/Admin/Category/CategoryAttribute/UpdateRequest.php
app/Http/Resources/Admin/Category/CategoryAttribute/AllResource.php
app/Http/Resources/Admin/Category/CategoryAttribute/OneResource.php
app/Http/Controllers/User/Category/CategoryController.php
tests/Feature/CategoryAttributeInheritanceTest.php
tests/Feature/CategoryDetailInheritanceTest.php
```

---

## 7) Verify

```bash
php artisan test --filter=CategoryAttributeInheritanceTest
php artisan test --filter=CategoryDetailInheritanceTest
```

Manual:

1. Create Weight on root → child product form sees Weight.  
2. Create Size on a subcategory → that branch and its children see Size; the categories above it do not, and a sibling branch does not.  
3. `GET .../categories/{deepId}/attributes` count matches cumulative set.  
4. `POST` attribute with subcategory `category_id` → **201**, row’s `category_id` = subcategory.

---

*Labs backend — category attribute inheritance (cumulative) · 6 Dec 2026*
