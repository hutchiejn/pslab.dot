<?php

namespace App\Http\Controllers;

use App\Services\ToolsDirectoryService;
use Illuminate\View\View;

class CryptoToolsController extends Controller
{
    public function index(ToolsDirectoryService $directory): View
    {
        return view('tools', ['tools' => $directory->catalog()]);
    }

    public function show(string $tool): View
    {
        $catalog = config('crypto-tools', []);

        abort_unless(is_array($catalog) && isset($catalog[$tool]) && is_array($catalog[$tool]), 404);

        return view('tools.crypto', ['slug' => $tool, 'tool' => $catalog[$tool]]);
    }
}
