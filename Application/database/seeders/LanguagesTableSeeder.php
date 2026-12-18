<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LanguagesTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $languages = [
            [
                'id' => 1,
                'name' => 'English',
                'flag' => 'images/flags/en.png',
                'code' => 'en',
                'direction' => 1,
                'sort_id' => 0,
                'created_at' => '2021-12-11 14:35:51',
                'updated_at' => '2023-02-17 19:24:05',
            ],
        ];

        foreach ($languages as $language) {
            $exists = DB::table('languages')->where('code', $language['code'])->exists();
            if (!$exists) {
                DB::table('languages')->insert($language);
            }
        }
    }
}
