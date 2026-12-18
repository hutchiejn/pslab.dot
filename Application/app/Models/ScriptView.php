<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ScriptView extends Model
{
    use HasFactory;

    protected $fillable = [
        'script_id',
        'ip_address',
        'viewed_date',
    ];

    protected $casts = [
        'viewed_date' => 'date',
    ];

    /**
     * Get the script that owns the view.
     */
    public function script()
    {
        return $this->belongsTo(Script::class);
    }

    /**
     * Record a unique view for a script by IP and date.
     *
     * @param int $scriptId
     * @param string $ipAddress
     * @return bool True if a new view was recorded, false if already exists
     */
    public static function recordView(int $scriptId, string $ipAddress): bool
    {
        $viewedDate = now()->toDateString();

        // Use firstOrCreate to avoid duplicate entries
        $view = self::firstOrCreate([
            'script_id' => $scriptId,
            'ip_address' => $ipAddress,
            'viewed_date' => $viewedDate,
        ]);

        // Return true if it was just created (wasRecentlyCreated)
        return $view->wasRecentlyCreated;
    }
}
