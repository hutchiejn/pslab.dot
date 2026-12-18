<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Display text only: preserve old domains, URLs, emails and internal identifiers.
        $pattern = '~(?<![\w./@:-])(?:pine\s?script\s?lab|crypto\s?bot)(?![\w./@-])~iu';
        foreach (['pages', 'blog_articles'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $columns = array_values(array_intersect(
                ['title', 'short_description', 'content'], Schema::getColumnListing($table)
            ));
            if ($columns === []) {
                continue;
            }
            DB::table($table)->select(['id', ...$columns])->orderBy('id')->chunkById(100, function ($rows) use ($table, $columns, $pattern) {
                foreach ($rows as $row) {
                    $changes = [];
                    foreach ($columns as $column) {
                        if (!is_string($row->$column)) {
                            continue;
                        }
                        $updated = preg_replace($pattern, 'Tradeless', $row->$column);
                        if ($updated !== null && $updated !== $row->$column) {
                            $changes[$column] = $updated;
                        }
                    }
                    if ($changes !== []) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            });
        }

        if (Schema::hasTable('settings')) {
            $setting = DB::table('settings')->where('key', 'general')->first();
            $general = $setting ? json_decode($setting->value, true) : null;
            if (is_array($general) && preg_match('~^(?:pine[ _]?script[ _]?lab|crypto[ _]?bot)$~i', $general['site_name'] ?? '')) {
                $general['site_name'] = 'Tradeless';
                DB::table('settings')->where('id', $setting->id)->update(['value' => json_encode($general)]);
            }
            \App\Models\Settings::flushCache();
        }
    }

    public function down(): void
    {
        // A former brand cannot be inferred safely after subsequent content edits.
    }
};
