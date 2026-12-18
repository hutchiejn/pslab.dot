<?php

namespace App\Models;

use App\Traits\HasLocalizedRoutes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ItemComment extends Model
{
    use HasFactory, HasLocalizedRoutes;

    protected static function boot()
    {
        parent::boot();

        static::created(function ($comment) {
            $comment->item->increment('total_comments');
        });

        static::deleted(function ($comment) {
            $comment->item->decrement('total_comments');
        });
    }

    protected $fillable = [
        'user_id',
        'author_id',
        'item_id',
        'created_at',
        'updated_at',
    ];

    protected $with = [
        'replies',
    ];

    public function getLink()
    {
        return $this->localizedRoute('items.comment', [
            'slug' => $this->item->slug,
            'id' => $this->item->id,
            'comment' => $this->id,
        ]);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function replies()
    {
        return $this->hasMany(ItemCommentReply::class);
    }
}
