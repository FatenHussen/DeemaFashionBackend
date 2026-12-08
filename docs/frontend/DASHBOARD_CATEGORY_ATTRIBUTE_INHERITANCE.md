# Dashboard — Category Attribute Inheritance

| | |
|--|--|
| **Audience** | Admin dashboard engineers only |
| **Date** | 6 December 2026 |
| **Repo** | `labs-admin-dashboard` |
| **API** | `DeemaBackend` — [`../BACKEND_CATEGORY_ATTRIBUTE_INHERITANCE.md`](../BACKEND_CATEGORY_ATTRIBUTE_INHERITANCE.md) |
| **Related** | Value IDs [`DASHBOARD_CATEGORY_ATTRIBUTE_VALUE_IDS.md`](./DASHBOARD_CATEGORY_ATTRIBUTE_VALUE_IDS.md) · Product UX [`dashboard.md`](./dashboard.md) §5–6 |
| **Model** | **Downward** — an attribute shows on that category and its children. Categories above it do not see it. Siblings stay separate. |

---

## Summary

| Action | Correct place |
|--------|----------------|
| Create / edit Color, Size, Weight… | **Any** category (root **or** subcategory) |
| List attributes for product / filter forms | Pass the **selected** `category_id` (deepest chosen level) |
| Put a product on a subcategory | Allowed — form attributes = cumulative inheritance for that id |

Do **not** treat attributes as “root only”. The API no longer returns 422 for subcategory `category_id`.

```
Food                 ← Weight. Also shows Color, Size, and Storage from its branches
 └─ Clothes          ← Color + Size. Shows Weight too. Does not show Storage
     └─ T-shirt      → Weight + Color + Size
 └─ Electronics      ← Storage. Shows Weight. Does not show Color or Size
```

---

## 1) Attribute management screen

| Behavior | Detail |
|----------|--------|
| Category picker | Allow **all** levels (not root-only) |
| Create submit | `POST /api/admin/category-attributes` with chosen `category_id` |
| List for a node | `GET /api/admin/category-attributes?category_id={id}` → cumulative set for that node |
| Response `category_id` | Where the attribute was **saved** |
| Response `root_category_id` | Tree root — display/meta only |

When editing value labels, always send `values[i][id]` — see [`DASHBOARD_CATEGORY_ATTRIBUTE_VALUE_IDS.md`](./DASHBOARD_CATEGORY_ATTRIBUTE_VALUE_IDS.md).

---

## 2) Product create / edit form

1. User picks category cascade (any depth).  
2. Final `category_id` = deepest non-empty select.  
3. Fetch attributes:

```http
GET /api/admin/category-attributes?category_id={selectedCategoryId}
```

4. On every change of category level → **re-fetch**. Do not cache only by `root_category_id` — sibling branches differ.  
5. Build variant options from returned attributes; persist `attributes_values_ids` (IDs, not names).

| Wrong | Right |
|-------|--------|
| Block create attribute unless root | Allow subcategory |
| Cache attributes for whole tree by root id | Refetch per selected `category_id` |
| Assume empty list = API error | Empty = no attrs on that path |

---

## 3) Inheritance rules (UI copy)

Use this language in helper text if needed:

- Adding an attribute on a category shares it with **all children under that category**. The categories above it do not receive it.  
- A sibling branch does not see attributes defined only on another branch.  
- Choosing a subcategory for a **product** chooses where the product lives; the option set is the attributes for that node (itself, parents, and children).

---

## 4) Product details (تفاصيل منتج)

Same inheritance as category variants. Not a copy of the rows.

```http
GET /api/admin/category-details?category_id={selectedCategoryId}
```

Refetch when the selected category changes. A detail on a branch shows on its children. The categories above it do not see it. A sibling branch does not see it.

## 5) Checklist

- [ ] Attribute create form: subcategory selectable; submit succeeds  
- [ ] Attribute list with deep `category_id` shows parent + local attrs  
- [ ] Product form refetches attributes when category changes
- [ ] Product form refetches `category-details?category_id=` the same way (details inherit like variants)  
- [ ] Product under subcategory can build SKUs from inherited + local attrs  
- [ ] Sibling category product does not show the other branch’s local-only attrs  
- [ ] Value rename keeps IDs (`DASHBOARD_CATEGORY_ATTRIBUTE_VALUE_IDS.md`)

---

## 6) Out of scope

Replacing parent attributes entirely on a subcategory (no merge), or “nearest defined only”, is **not** supported. Do not build UI that promises per-leaf exclusive sets without a backend change.

---

*Labs dashboard — category attribute inheritance · 6 Dec 2026*
