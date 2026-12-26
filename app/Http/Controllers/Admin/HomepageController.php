<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\HomepageVersions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Which homepage visitors see. Only the official InfoDot account may look at this or change it (owner, 2026-12-26).
 */
class HomepageController extends Controller
{
    public function show(Request $request): View
    {
        $this->official($request);

        return view('admin.homepage.show', ['versions' => HomepageVersions::VERSIONS, 'current' => HomepageVersions::current()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->official($request);
        $key = $request->validate(['version' => ['required', 'string', Rule::in(HomepageVersions::keys())]])['version'];
        HomepageVersions::choose($key, $request->user()->getKey());

        return redirect()->route('admin.homepage')->with('status', HomepageVersions::VERSIONS[$key]['name'].' is now the homepage.');
    }

    public function preview(Request $request, string $version): View
    {
        $this->official($request);
        abort_unless(array_key_exists($version, HomepageVersions::VERSIONS), 404);

        return view(HomepageVersions::view($version));
    }

    private function official(Request $request): void
    {
        abort_unless($request->user()?->isOfficialAccount() === true, 403);
    }
}
