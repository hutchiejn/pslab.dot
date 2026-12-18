<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Build Path
    |--------------------------------------------------------------------------
    |
    | The public path where Vite will output the built assets.
    |
    */

    'build_path' => env('VITE_BUILD_PATH', '../assets/build'),

    /*
    |--------------------------------------------------------------------------
    | Manifest Path
    |--------------------------------------------------------------------------
    |
    | The path to the manifest file that Vite generates.
    |
    */

    'manifest_path' => env('VITE_MANIFEST_PATH', base_path('assets/build/manifest.json')),

];
