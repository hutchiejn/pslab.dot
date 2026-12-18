<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AffiliateMaterial extends Model
{
    public const CATEGORIES = [
        'social' => 'Social Media Posts',
        'stories' => 'Stories',
        'banners' => 'Website Banners',
        'promotional' => 'Promotional Graphics',
        'brand' => 'Brand Assets',
    ];

    protected $guarded = ['id'];

    protected $casts = ['is_published' => 'boolean'];

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }
}
