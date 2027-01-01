<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $fillable = [
        'title', 'slug', 'content', 'template', 'meta_title', 'meta_description', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Core pages wired to fixed public routes: never deletable/renamed by slug. */
    public const CORE_SLUGS = ['about-us', 'privacy-policy', 'terms-and-conditions'];

    public function isCore(): bool
    {
        return in_array($this->slug, self::CORE_SLUGS, true);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
