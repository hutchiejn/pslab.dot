<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StorageProvidersTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $providers = [
            [
                'id' => 1,
                'name' => 'Local Storage',
                'alias' => 'local',
                'handler' => 'App\\Http\\Controllers\\Storage\\LocalController',
                'logo' => 'images/storage/local.png',
                'credentials' => '{}',
                'status' => 1,
                'created_at' => '2022-02-20 21:13:06',
                'updated_at' => '2023-01-29 10:04:04',
            ],
            [
                'id' => 2,
                'name' => 'Amazon S3',
                'alias' => 's3',
                'handler' => 'App\\Http\\Controllers\\Storage\\AmazonController',
                'logo' => 'images/storage/amazon.png',
                'credentials' => '{"access_key_id":null,"secret_access_key":null,"default_region":null,"bucket":null,"url":null,"endpoint":null}',
                'status' => 0,
                'created_at' => '2022-02-20 21:12:55',
                'updated_at' => '2024-11-02 12:08:06',
            ],
            [
                'id' => 4,
                'name' => 'Digitalocean Spaces',
                'alias' => 'digitalocean',
                'handler' => 'App\\Http\\Controllers\\Storage\\DigitaloceanController',
                'logo' => 'images/storage/digitalocean.png',
                'credentials' => '{"access_key_id":"DO004JEKNBNJ8J96EP3B","secret_access_key":"gv\\/YwDUbfZ2KmefVfzMOcni3xThLKRqtHcB6t5jiQG4","default_region":"sgp1","bucket":"repos","url":"https:\\/\\/repos.sgp1.cdn.digitaloceanspaces.com","endpoint":"https:\\/\\/sgp1.digitaloceanspaces.com"}',
                'status' => 1,
                'created_at' => '2022-02-20 21:13:06',
                'updated_at' => '2026-01-13 01:23:42',
            ],
            [
                'id' => 5,
                'name' => 'Wasabi Cloud Storage',
                'alias' => 'wasabi',
                'handler' => 'App\\Http\\Controllers\\Storage\\WasabiController',
                'logo' => 'images/storage/wasabi.png',
                'credentials' => '{"access_key_id":null,"secret_access_key":null,"default_region":null,"bucket":null,"url":null,"endpoint":null}',
                'status' => 0,
                'created_at' => '2022-02-20 21:13:01',
                'updated_at' => '2023-11-11 11:41:40',
            ],
            [
                'id' => 6,
                'name' => 'Cloudflare R2',
                'alias' => 'cloudflare',
                'handler' => 'App\\Http\\Controllers\\Storage\\CloudflareR2Controller',
                'logo' => 'images/storage/cloudflare.png',
                'credentials' => '{"access_key_id":null,"secret_access_key":null,"default_region":null,"bucket":null,"url":null,"endpoint":null}',
                'status' => 0,
                'created_at' => '2022-05-17 22:23:27',
                'updated_at' => '2024-11-02 12:09:32',
            ],
            [
                'id' => 7,
                'name' => 'Idrive E2',
                'alias' => 'idrive',
                'handler' => 'App\\Http\\Controllers\\Storage\\IdriveE2Controller',
                'logo' => 'images/storage/idrive.png',
                'credentials' => '{"access_key_id":null,"secret_access_key":null,"default_region":null,"bucket":null,"url":null,"endpoint":null}',
                'status' => 0,
                'created_at' => '2022-05-17 22:23:27',
                'updated_at' => '2023-02-17 23:23:18',
            ],
            [
                'id' => 8,
                'name' => 'Storj',
                'alias' => 'storj',
                'handler' => 'App\\Http\\Controllers\\Storage\\StorjController',
                'logo' => 'images/storage/storj.png',
                'credentials' => '{"access_key_id":null,"secret_access_key":null,"default_region":null,"bucket":null,"url":null,"endpoint":null}',
                'status' => 0,
                'created_at' => '2022-05-17 22:23:27',
                'updated_at' => '2024-02-14 12:20:16',
            ],
            [
                'id' => 9,
                'name' => 'Backblaze B2 Cloud Storage',
                'alias' => 'backblaze',
                'handler' => 'App\\Http\\Controllers\\Storage\\BackblazeController',
                'logo' => 'images/storage/backblaze.png',
                'credentials' => '{"access_key_id":null,"secret_access_key":null,"default_region":null,"bucket":null,"url":null,"endpoint":null}',
                'status' => 0,
                'created_at' => '2022-02-20 20:13:01',
                'updated_at' => '2024-02-13 12:50:40',
            ],
        ];

        foreach ($providers as $provider) {
            $exists = DB::table('storage_providers')->where('alias', $provider['alias'])->exists();
            if (!$exists) {
                DB::table('storage_providers')->insert($provider);
            }
        }
    }
}
