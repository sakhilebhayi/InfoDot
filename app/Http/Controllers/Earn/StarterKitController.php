<?php

namespace App\Http\Controllers\Earn;

use App\Http\Controllers\Controller;
use App\Models\BusinessPack;
use App\Models\User;
use App\Services\Earn\EarnFeatures;
use App\Services\Earn\StarterKits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Starter kits (R-76 P3): set up a pack's business in one step, then a checklist to the first payment. A 404 until the feature is open. */
class StarterKitController extends Controller
{
    public function __construct(private readonly EarnFeatures $features, private readonly StarterKits $kits) {}

    public function show(Request $request, BusinessPack $pack): View
    {
        $user = $this->guard($request, $pack);
        $kit = $this->kits->for($user, $pack);

        return view('earn.kit', ['pack' => $pack, 'kit' => $kit, 'steps' => $kit ? $this->kits->steps($kit, $pack) : [],
            'suggestedName' => trim(strtok((string) $user->name, ' ').' '.$pack->title), 'platformSteps' => $this->kits->platformSteps($pack)]);
    }

    public function store(Request $request, BusinessPack $pack): RedirectResponse
    {
        $user = $this->guard($request, $pack);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120']], ['name.required' => 'Give your business a name. You can change it later.']);
        $this->kits->setUp($user, $pack, $data['name']);

        return redirect()->route('earn.kit', $pack)->with('status', 'Your starter kit is ready. Work down the list below.');
    }

    public function tick(Request $request, BusinessPack $pack): RedirectResponse
    {
        $user = $this->guard($request, $pack);
        $data = $request->validate(['step' => ['required', 'string', Rule::in(array_keys($this->kits->platformSteps($pack)))], 'done' => ['required', 'boolean']]);
        $kit = $this->kits->for($user, $pack);
        abort_if($kit === null, 404);
        $this->kits->tick($kit, $pack, $data['step'], (bool) $data['done']);

        return redirect()->route('earn.kit', $pack);
    }

    private function guard(Request $request, BusinessPack $pack): User
    {
        $this->features->abortUnless('starter_kits');
        abort_unless($pack->status === BusinessPack::PUBLISHED, 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
