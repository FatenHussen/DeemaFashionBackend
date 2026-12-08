# Website — Category Attribute Inheritance

| | |
|--|--|
| **Audience** | Website / storefront engineers only |
| **Date** | 6 December 2026 |
| **Repo** | website (Labs / Dima / Tik Mart twins) |
| **API** | `DeemaBackend` — [`../BACKEND_CATEGORY_ATTRIBUTE_INHERITANCE.md`](../BACKEND_CATEGORY_ATTRIBUTE_INHERITANCE.md) |
| **Related** | Filters [`web.md`](./web.md) · Value IDs [`WEB_CATEGORY_ATTRIBUTE_VALUE_IDS.md`](./WEB_CATEGORY_ATTRIBUTE_VALUE_IDS.md) · Dashboard [`DASHBOARD_CATEGORY_ATTRIBUTE_INHERITANCE.md`](./DASHBOARD_CATEGORY_ATTRIBUTE_INHERITANCE.md) |
| **Model** | **Downward** — chips/filters for a category = attrs on that node + ancestors. Children inherit. Parents do not see a branch’s own attrs |

---

## Summary

Storefront never creates category attributes. It **reads** the cumulative set for the category the user is browsing (or the product’s category).

| Surface | Endpoint | Behavior |
|---------|----------|----------|
| Category filter chips | `GET /api/user/categories/{categoryId}/attributes` | Cumulative for that id |
| Product listing filters | Same + `attribute_values` on `GET /api/user/products` | Filter by value **IDs** |
| Product detail options | Product payload (`shop_variants` / `attributes_map`) | Not the category attributes list |

```
User opens “Food”
→ attributes API returns Weight plus Color/Size (from Clothes) and Storage (from Electronics)

User opens “T-shirt”
→ Weight + Color/Size, not Storage
```

---

## 1) Fetch attributes for a category page

```http
GET /api/user/categories/{categoryId}/attributes
Accept-Language: ar|en
```

Example payload:

```json
{
  "data": [
    {
      "id": 10,
      "category_id": 5,
      "root_category_id": 1,
      "name": { "ar": "اللون", "en": "Color" },
      "type": "color",
      "values": [
        { "id": 31, "name": { "ar": "أحمر", "en": "Red" }, "hex": "#FF0000" }
      ]
    }
  ]
}
```

| Field | Use on web |
|-------|------------|
| `id` / `values[].id` | Filter keys — never names |
| `category_id` | Where attr was defined (optional badge) |
| `root_category_id` | Meta only — **do not** key a single cache for all descendants |
| `type` | `square` \| `circle` \| `color` — chip UI |
| empty `data` | Hide filter block; not an error |

---

## 2) When to refetch

| Event | Action |
|-------|--------|
| Open any category (including root) | Fetch attributes for that id |
| Navigate to child / sibling category | **Refetch** — sets differ by branch |
| Change PLP category filter | Refetch chips for new `category_id` |
| Product detail | Use product variant data; do not replace with category attributes endpoint |

Wrong: load once by `root_category_id` and reuse for every subcategory.  
Right: always request with the **current** category id.

---

## 3) Product list filters

```http
GET /api/user/products?category_id=12&attribute_values=31,40
GET /api/user/products?category_id=12&attribute_values[]=31&attribute_values[]=40
```

| Rule | Detail |
|------|--------|
| `category_id` | Category + **all descendants** (server-side subtree) |
| `attribute_values` | Value IDs; **OR** logic |
| Names after rename | IDs stable — show labels from latest GET |

Full filter contract: [`web.md`](./web.md) (products filters section) · [`WEB_CATEGORY_ATTRIBUTE_VALUE_IDS.md`](./WEB_CATEGORY_ATTRIBUTE_VALUE_IDS.md).

---

## 4) Checklist

- [ ] Chips appear on root and deep categories  
- [ ] Changing category refetches attributes (sibling branches can differ)  
- [ ] Filters send value IDs, not labels  
- [ ] Empty attributes → no broken empty-error UI  
- [ ] PDP options come from product variants, not category attributes list alone  
- [ ] Color chips use `hex` when present; null → neutral grey (see color-hex docs)

---

## 5) Port note (Dima / Tik Mart)

Same endpoints and cumulative rules. Keep brand/theme local; do not reintroduce root-only attribute UX.

---

*Labs website — category attribute inheritance · 6 Dec 2026*
