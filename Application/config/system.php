<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Author Information
    |--------------------------------------------------------------------------
    |
    | Set the details of the package author.
    |
     */

    'author' => [
        'name' => env('SYSTEM_AUTHOR_NAME', 'PinescriptLab'),
        'email' => env('SYSTEM_AUTHOR_EMAIL', ''),
        'website' => env('SYSTEM_AUTHOR_WEBSITE', ''),
        'profile' => env('SYSTEM_AUTHOR_PROFILE', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Item Information
    |--------------------------------------------------------------------------
    |
    | Define information about the package item.
    |
     */

    'item' => [
        'alias' => env('SYSTEM_ITEM_ALIAS', 'PinescriptLab'),
        'version' => '1.7',
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo Mode
    |--------------------------------------------------------------------------
    |
    | Enable or disable the system demo mode.
    |
     */

    'demo_mode' => env('DEMO_MODE', false),

    /*
    |--------------------------------------------------------------------------
    | License Information
    |--------------------------------------------------------------------------
    |
    | Set the API endpoint and type for license validation.
    |
     */

    'license' => [
        'api' => env('SYSTEM_LICENSE_API', ''),
        'type' => env('LICENSE_TYPE', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Installation Settings
    |--------------------------------------------------------------------------
    |
    | Configure various installation settings.
    |
     */

    'install' => [
        'requirements' => env('VR_REQUIREMENTS', false),
        'file_permissions' => env('VR_FILEPERMISSIONS', false),
        'license' => env('VR_LICENSE', false),
        'database_info' => env('VR_DATABASEINFO', false),
        'database_import' => env('VR_DATABASEIMPORT', false),
        'complete' => env('VR_COMPLETE', false),
    ],
];
