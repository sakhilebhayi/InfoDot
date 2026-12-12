<?php

namespace App\Http\Controllers\Earn;

use App\Http\Controllers\Controller;
use App\Models\BusinessPack;
use App\Models\BusinessPackSuggestion;
use App\Models\User;
use App\Services\Earn\PackReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The business-pack review queue (R-76 rule 6): every pack is read, corrected if needed and published by a reviewer before anyone sees it.
 * Moderators and platform administrators with two-factor only; a 404 for everyone else. Open whether or not the packs feature is, so the
 * first packs can be reviewed before the owner opens them.
 */
class PackReviewController extends Controller
{
    public function __construct(private readonly PackReview $review) {}

    public function index(Request $request): View
    {
        $this->reviewer($request);

        return view('earn.review', [
            'waiting' => BusinessPack::where('status', BusinessPack::IN_REVIEW)->orderBy('title')->get(),
            'published' => BusinessPack::where('status', BusinessPack::PUBLISHED)->orderBy('title')->get(),
            'withdrawn' => BusinessPack::where('status', BusinessPack::WITHDRAWN)->orderBy('title')->get(),
            'suggestions' => BusinessPackSuggestion::with('pack:id,slug,title')->where('status', 'open')->orderBy('id')->get(),
        ]);
    }

    public function edit(Request $request, BusinessPack $pack): View
    {
        $this->reviewer($request);

        return view('earn.review-pack', ['pack' => $pack]);
    }

    public function update(Request $request, BusinessPack $pack): RedirectResponse
    {
        $reviewer = $this->reviewer($request);
        $rules = ['title' => ['required', 'string', 'max:120'], 'offer' => ['required', 'string', 'max:400']];

        foreach (array_keys(BusinessPack::SECTIONS) as $section) {
            // The step-by-step path and the sources are optional: the first ten packs have neither.
            $rules[$section] = [in_array($section, ['steps', 'sources'], true) ? 'nullable' : 'required', 'string', 'max:5000'];
        }

        $this->review->edit($reviewer, $pack, $request->validate($rules));

        return redirect()->route('earn.review.edit', $pack)->with('status', $pack->status === BusinessPack::IN_REVIEW ? 'Saved. The pack is waiting for review.' : 'No changes.');
    }

    public function publish(Request $request, BusinessPack $pack): RedirectResponse
    {
        $reviewer = $this->reviewer($request);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->review->publish($reviewer, $pack, $data['note'] ?? null);

        return redirect()->route('earn.review')->with('status', '“'.$pack->title.'” is published.');
    }

    public function withdraw(Request $request, BusinessPack $pack): RedirectResponse
    {
        $reviewer = $this->reviewer($request);
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->review->withdraw($reviewer, $pack, $data['note']);

        return redirect()->route('earn.review')->with('status', '“'.$pack->title.'” is withdrawn.');
    }

    public function suggestion(Request $request, BusinessPackSuggestion $suggestion): RedirectResponse
    {
        $this->reviewer($request);
        $data = $request->validate(['status' => ['required', 'in:used,dismissed']]);
        $suggestion->forceFill(['status' => $data['status']])->save();

        return redirect()->route('earn.review')->with('status', 'Suggestion marked '.$data['status'].'.');
    }

    private function reviewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && PackReview::canReview($user), 404);

        return $user;
    }
}
