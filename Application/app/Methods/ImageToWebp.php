<?php

namespace App\Methods;

use Intervention\Image\ImageManager;

class ImageToWebp
{
    public function convert($image)
    {
        return app(ImageManager::class)
            ->decode($image)
            ->encodeUsingMediaType('image/webp');
    }
}
