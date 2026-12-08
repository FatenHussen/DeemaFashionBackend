# الداشبورد — إنشاء متجر بواجهة وحدة (بدون فورم بائع منفصل)

> **أرسلوا هذا الملف لفريق الداشبورد فقط.**  
> **آخر تحديث:** 4 كانون الأول 2026  
> Base: `/api/admin` + Admin token  
> **الباك جاهز بعد `git pull` + `php artisan migrate`**  
> سجل الداش: [`CHANGES_DASHBOARD_UNIFIED_SHOP_CREATE_2026_12_04.md`](./CHANGES_DASHBOARD_UNIFIED_SHOP_CREATE_2026_12_04.md)  
> سجل الباك: [`../CHANGES_BACKEND_UNIFIED_SHOP_CREATE_2026_12_04.md`](../CHANGES_BACKEND_UNIFIED_SHOP_CREATE_2026_12_04.md)  
> ويب: [`WEB_VENDOR_NO_STORE_NAME.md`](./WEB_VENDOR_NO_STORE_NAME.md)  
> متجر واحد لكل بائع: [`DASHBOARD_NO_SHOP_BRANCHES.md`](./DASHBOARD_NO_SHOP_BRANCHES.md)

**ما في داعي فورمَين.** بائع واحد = متجر واحد → واجهة وحدة على `/shop/create` (ومثلها مطعم / مزوّد خدمة).

الأدمن يملأ **اسم المتجر + المالك + العقد** مرة واحدة. الباك ينشئ `vendor` ثم `shop`.

`/vendor/create` يحوّل إلى `/shop/create`.  
**السايدبار:** ما في عنصر «البائعين» — الدخول من **المتاجر** فقط.

---

## الفهرس

1. [القاعدة](#1-القاعدة)
2. [إنشاء متجر (الواجهة الوحدة)](#2-إنشاء-متجر-الواجهة-الوحدة)
3. [تعديل متجر](#3-تعديل-متجر)
4. [غلط vs صح](#4-غلط-vs-صح)
5. [Checklist](#5-checklist)

---

## 1) القاعدة

| قبل | بعد |
|-----|-----|
| `/vendor/create` ثم `/shop/create` + اختيار بائع | **فورم واحد** `/shop/create` |
| اسم متجر على البائع + على المتجر | اسم المتجر **فقط** على المتجر (`name.ar` / `name.en`) |
| اختيار `vendor_id` من قائمة | بيانات المالك/العقد في نفس الفورم؛ الباك يبني البائع |

---

## 2) إنشاء متجر (الواجهة الوحدة)

```http
POST /api/admin/shops
```

**لا ترسلوا `vendor_id` عند الإنشاء.** أرسلوا حقول المالك مع المتجر:

| حقل | إلزامي؟ | ملاحظة |
|-----|---------|--------|
| كل حقول المتجر والمالك والعقد | **لا** — كلها اختيارية | إن وُجدت قيم غلط (إيميل/هاتف) تتحقق الصيغة فقط |
| `name.ar` / `name.en` | لا | **اسم المتجر** عند التعبئة |
| `owner_name` + العقد | لا | ينشئ البائع حتى لو فاضيين |
| `contract_number` | لا | إن انرسل لازم يكون فريد |
| باقي الحقول | لا | منطقة، خدمات، شعار… |

بعد `git pull`: شغّلوا `php artisan migrate` (هجرة حقول البائع nullable).

```js
// ✅ صح — واجهة وحدة
await api.post('/api/admin/shops', formDataWith({
  'name[ar]': storeNameAr,
  'name[en]': storeNameEn,
  'address[ar]': addressAr,
  'address[en]': addressEn,
  phone: phone,
  owner_name: ownerName,
  owner_phone: ownerPhone,
  contract_date: contractDate,
  contract_number: contractNumber,
  contract_duration_months: 12,
  // … بدون vendor_id
}));

// ❌ غلط — فورم بائع منفصل ثم اختيار بائع
await api.post('/api/admin/vendors', { … });
await api.post('/api/admin/shops', { vendor_id, … });
```

---

## 3) تعديل متجر

```http
PUT/PATCH /api/admin/shops/{id}
```

- أرسلوا `vendor_id` الموجود + حقول المالك/العقد إن تغيّرت — الباك يحدّث البائع المرتبط.
- اسم المتجر يبقى على `name.*` فقط.

تعديل بائع من `/vendor/update/:id` يبقى ممكناً للعقد فقط؛ الإنشاء الجديد من المتجر.

---

## 4) غلط vs صح

| غلط | صح |
|-----|-----|
| إنشاء بائع ثم متجر كخطوتين للأدمن | إنشاء من `/shop/create` فقط |
| دروب داون بائع على فورم المتجر عند الإنشاء | حقول مالك + عقد في نفس الفورم |
| `vendor.name` كاسم متجر | `shop.name` |

---

## 5) Checklist

- [ ] `/shop/create` فيه مالك + عقد + اسم المتجر — بدون اختيار بائع
- [ ] `POST /api/admin/shops` ينجح **بدون** `vendor_id` مع `owner_name` والعقد
- [ ] `/vendor/create` يحوّل لـ `/shop/create`
- [ ] قائمة البائعين: زر الإنشاء يفتح `/shop/create`
- [ ] تعديل المتجر يحمّل بيانات المالك من `vendor` ويقدر يحدّثها

---

*Labs: `labs-admin-dashboard` — `src/pages/dashboard/vendor/view/shop/Create.tsx`*
