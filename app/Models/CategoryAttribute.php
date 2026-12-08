<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Translatable\HasTranslations;

class CategoryAttribute extends Model
{
    use HasFactory, HasTranslations, LogsActivity;

    protected $table = 'category_attributes';

    protected $fillable = [
        'category_id',
        'name',
        'type',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public $translatable = [
        'name',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function values()
    {
        return $this->hasMany(AttributeValue::class);
    }

    /**
     * Attributes that apply to this category: defined on it or any ancestor.
     * Children inherit them. Categories above a branch do not. Siblings stay separate.
     */
    public function scopeForCategoryTree($query, ?int $categoryId)
    {
        $ids = Category::inheritanceSourceIds($categoryId);

        if ($ids === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('category_id', $ids);
    }
}
