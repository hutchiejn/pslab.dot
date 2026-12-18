<?php

namespace App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Market extends Model
{
    use HasFactory, Sluggable;

    protected $fillable = [
        'name',
        'slug',
        'description',
    ];

    /**
     * Return the sluggable configuration array for this model.
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'name',
            ],
        ];
    }

    /**
     * Get the scripts for this market.
     */
    public function scripts()
    {
        return $this->hasMany(Script::class);
    }

    /**
     * Get the route link for this market.
     */
    public function getLink(): string
    {
        return route('scripts.index', ['market' => $this->id]);
    }
}
