<?php

namespace App\Services\Admin;

use App\Http\Resources\Vendor\AllResource;
use App\Http\Resources\Vendor\AdminOneResource;
use App\Models\Vendor;
use App\Services\BaseService;

class VendorService extends BaseService
{
    private array $unsupportedColumns = [
        'commission_type',
        'fixed_commission',
        'settlement_cycle',
    ];

    public function __construct(Vendor $model)
    {
        $this->model      = $model;
        $this->resource   = AdminOneResource::class;
        $this->collection = AllResource::class;
        $this->pagination = true;
        $this->searchableFields = ['id', 'name', 'owner_name', 'owner_phone'];
        $this->singleImages = [
            'logo'  => 'logo',
        ];
    }

    public function create($data)
    {
        return parent::create($this->sanitizeUnsupportedColumns($this->ensureVendorName($data)));
    }

    public function update($id, array $data)
    {
        return parent::update($id, $this->sanitizeUnsupportedColumns($this->ensureVendorName($data)));
    }

    private function sanitizeUnsupportedColumns(array $data): array
    {
        foreach ($this->unsupportedColumns as $column) {
            unset($data[$column]);
        }

        return $data;
    }

    /**
     * Store name belongs on the shop. When vendor name is missing, use owner_name or placeholder.
     */
    private function ensureVendorName(array $data): array
    {
        $ownerName = isset($data['owner_name']) && is_string($data['owner_name'])
            ? trim($data['owner_name'])
            : '';

        $name = $data['name'] ?? [];
        if (! is_array($name)) {
            $name = [];
        }

        $fallback = $ownerName !== '' ? $ownerName : '—';

        if (! filled($name['ar'] ?? null)) {
            $name['ar'] = $fallback;
        }
        if (! filled($name['en'] ?? null)) {
            $name['en'] = $fallback;
        }

        $data['name'] = $name;

        return $data;
    }
}
