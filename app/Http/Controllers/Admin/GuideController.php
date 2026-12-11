<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Cms;
use Illuminate\View\View;

class GuideController extends Controller
{
    public function index(): View
    {
        $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;

        return view('admin.guide.index', [
            'isSuperAdmin' => $isSuperAdmin,
            'blogLabel' => Cms::blogLabel(),
            'blogSlug' => Cms::blogSlug(),
            'modules' => Cms::enabledModules(),
        ]);
    }
}
