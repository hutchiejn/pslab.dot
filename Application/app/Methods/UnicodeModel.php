<?php

namespace App\Methods;

use Illuminate\Database\Eloquent\Model;

abstract class UnicodeModel extends Model
{
    protected function asJson($value, $flags = 0)
    {
        return parent::asJson(
            $value,
            $flags | JSON_UNESCAPED_UNICODE
        );
    }
}
