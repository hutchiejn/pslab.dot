<?php

namespace App\Methods;

use Intervention\Image\Format;
use Intervention\Image\ImageManager;

class ImageToWebp
{
    public function convert($image): string
    {
        return (string) app(ImageManager::class)->decode($image)
            ->encodeUsingFormat(Format::WEBP, quality: 90);
    }
}
