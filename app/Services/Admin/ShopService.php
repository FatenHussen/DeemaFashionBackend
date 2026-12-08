<?php

namespace App\Services\Admin;

use App\Authorization\CityAccess;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Shop;
use App\Models\Vendor;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Http\Resources\Shop\AllResource;
use App\Http\Resources\Shop\AdminOneResource;

class ShopService extends BaseService
{
    private const VENDOR_OWNER_FIELDS = [
        'owner_name',
        'owner_phone',
        'commercial_register',
        'contract_date',
        'contract_number',
        'contract_duration_months',
    ];

    public function __construct(Shop $model)
    {
        $this->model      = $model;
        $this->resource   = AdminOneResource::class;
        $this->collection = AllResource::class;
        $this->searchableFields = ['name', 'description'];
        $this->sortableFields   = ['id'];
        $this->relations = ['vendor', 'services', 'area', 'coupons', 'categories'];
        $this->pagination = true;

        $this->syncRelations = [
            'services'   => 'service_ids',
            'badges'   => 'badges',
            'coupons'  => 'coupon_ids',
            'categories' => 'category_ids',
        ];

        $this->mediaCollections = [
            // 'logo' => [
            //     'collection' => 'logo',
            //     'type'       => 'single',
            // ],
            'cover_images' => [
                'collection' => 'cover',
                'type'       => 'multiple',
            ],
        ];

        $this->singleImages = [
            'logo'  => 'logo',
        ];
    }

    public function create($data)
    {
        return DB::transaction(function () use ($data) {
            $data = $this->prepareShopWriteData($data);

            if (! empty($data['vendor_id'])) {
                $this->guardOneShopPerVendor($data['vendor_id']);
            }

            $this->ensureVendorForShopCreate($data);
            $this->expandCategoryIdsWithDescendants($data);

            return parent::create($this->shopAttributes($data));
        });
    }

    public function update($id, array $data)
    {
        return DB::transaction(function () use ($id, $data) {
            $data = $this->prepareShopWriteData($data, true);

            if (! empty($data['vendor_id'])) {
                $this->guardOneShopPerVendor($data['vendor_id'], $id);
            }

            $this->syncVendorOwnerFields($id, $data);
            $this->expandCategoryIdsWithDescendants($data);

            return parent::update($id, $this->shopAttributes($data));
        });
    }

    private function ensureVendorForShopCreate(array &$data): void
    {
        $owner = $this->ownerFieldsFromPayload($data);
        $vendorId = $data['vendor_id'] ?? null;

        if (! $this->isBlankVendorId($vendorId)) {
            $this->updateVendorOwner($vendorId, $owner);

            return;
        }

        $vendor = Vendor::query()->create(array_merge($owner, [
            'name' => $this->vendorNameSeed($data),
            'is_active' => true,
        ]));

        $data['vendor_id'] = $vendor->id;
    }

    private function syncVendorOwnerFields(int|string $shopId, array $data): void
    {
        $owner = $this->ownerFieldsFromPayload($data);
        if ($owner === []) {
            return;
        }

        $shop = Shop::query()->find($shopId);
        if (! $shop) {
            return;
        }

        $vendorId = $data['vendor_id'] ?? $shop->vendor_id;
        $this->updateVendorOwner($vendorId, $owner);
    }

    private function updateVendorOwner(mixed $vendorId, array $owner): void
    {
        if ($owner === [] || $this->isBlankVendorId($vendorId)) {
            return;
        }

        Vendor::query()->find($vendorId)?->update($owner);
    }

    private function prepareShopWriteData(array $data, bool $isUpdate = false): array
    {
        if (array_key_exists('vendor_id', $data) && $this->isBlankVendorId($data['vendor_id'])) {
            unset($data['vendor_id']);
        }

        if (! $isUpdate || array_key_exists('name', $data)) {
            $data['name'] = $this->normalizedShopName($data['name'] ?? null);
        }

        return $data;
    }

    private function normalizedShopName(mixed $name): array
    {
        if (! is_array($name)) {
            return ['ar' => '', 'en' => ''];
        }

        $ar = trim((string) ($name['ar'] ?? ''));
        $en = trim((string) ($name['en'] ?? ''));

        if ($ar === '' && $en === '') {
            return ['ar' => '', 'en' => ''];
        }

        return $name;
    }

    private function vendorNameSeed(array $data): array
    {
        $owner = trim((string) ($data['owner_name'] ?? ''));
        if ($owner !== '') {
            return ['ar' => $owner, 'en' => $owner];
        }

        $name = $data['name'] ?? null;
        if (is_array($name)) {
            $ar = trim((string) ($name['ar'] ?? ''));
            $en = trim((string) ($name['en'] ?? ''));
            if ($ar !== '' || $en !== '') {
                return [
                    'ar' => $ar !== '' ? $ar : $en,
                    'en' => $en !== '' ? $en : $ar,
                ];
            }
        }

        return ['ar' => '—', 'en' => '—'];
    }

    private function ownerFieldsFromPayload(array $data): array
    {
        $fields = [];

        foreach (self::VENDOR_OWNER_FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];
            $fields[$field] = $value === '' ? null : $value;
        }

        return $fields;
    }

    private function shopAttributes(array $data): array
    {
        foreach (self::VENDOR_OWNER_FIELDS as $field) {
            unset($data[$field]);
        }

        return $data;
    }

    private function guardOneShopPerVendor(int|string $vendorId, int|string|null $ignoreShopId = null): void
    {
        $query = Shop::query()->where('vendor_id', $vendorId);

        if ($ignoreShopId !== null && $ignoreShopId !== '') {
            $query->whereKeyNot($ignoreShopId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'vendor_id' => [__('custom.shops.vendor_already_has_shop')],
            ]);
        }
    }

    /**
     * Admin picks root categories only; sync the full subtree so filters
     * and product matching still work for every child under those roots.
     */
    protected function expandCategoryIdsWithDescendants(array &$data): void
    {
        if (!array_key_exists('category_ids', $data)) {
            return;
        }

        if (!is_array($data['category_ids'])) {
            $data['category_ids'] = [];

            return;
        }

        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id) => (int) $id,
            $data['category_ids']
        ))));

        $data['category_ids'] = Category::expandIdsToSubtrees($ids);
    }

    private function isBlankVendorId(mixed $vendorId): bool
    {
        if (is_string($vendorId)) {
            $vendorId = trim($vendorId);
        }

        return $vendorId === null || $vendorId === '' || $vendorId === '0' || $vendorId === 0;
    }

    public function queryBuilder($query, $filters = [], $config = [])
    {
        if (!empty($filters['shop_type'])) {
            match ($filters['shop_type']) {
                'restaurant' => $query->where('is_restaurant', true),
                'service_provider' => $query->where('is_service_provider', true),
                'store' => $query
                    ->where('is_restaurant', false)
                    ->where('is_service_provider', false),
                default => null,
            };

            unset($filters['shop_type']);
        }

        if (!empty($filters['shop_status'])) {
            $shopStatus = $filters['shop_status'];
            unset($filters['shop_status']);

            if ($shopStatus === 'active') {
                $query->where('is_active', true);
            }

            if ($shopStatus === 'inactive') {
                $query->where('is_active', false);
            }

            if (in_array($shopStatus, ['open', 'closed'], true)) {
                $day = strtolower(now()->englishDayOfWeek);
                $nowTime = now()->format('H:i');
                $dayPath = '$."' . $day . '"';

                $applyOpenCondition = function ($q) use ($dayPath, $nowTime): void {
                    $q->whereRaw("JSON_EXTRACT(working_hours, ?) IS NOT NULL", [$dayPath])
                        ->whereRaw(
                            "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(working_hours, ?)), 'false') IN ('false', '0')",
                            [$dayPath . '.closed']
                        )
                        ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(working_hours, ?)) <= ?", [$dayPath . '.open', $nowTime])
                        ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(working_hours, ?)) >= ?", [$dayPath . '.close', $nowTime]);
                };

                if ($shopStatus === 'open') {
                    $query->where($applyOpenCondition);
                }

                if ($shopStatus === 'closed') {
                    $query->where(function ($q) use ($applyOpenCondition): void {
                        $q->whereNot($applyOpenCondition);
                    });
                }
            }
        }

        return parent::queryBuilder($query, $filters, $config);
    }

    protected function applyAdminCityRestriction(Builder $query): Builder
    {
        $admin = auth('admin')->user();
        if (! $admin instanceof Admin) {
            return $query;
        }

        return CityAccess::for($admin)->constrainShops($query);
    }
}
