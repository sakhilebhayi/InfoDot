<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Models\SavedSolution;
use App\Models\Solutions;
use App\Services\Journey\JourneyKnowledge;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * R-78 phase 3: the business knowledge page (the 14 journey categories, in an order that suits the person) and the private "save for later" list on
 * solutions, with a done mark the person sets themselves. Only solutions the person may already open can be saved.
 */
class KnowledgeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('journey.knowledge', ['categories' => JourneyKnowledge::for($user), 'saved' => JourneyKnowledge::saved($user)]);
    }

    /** Saves a solution, or removes it from the list if it is already there. */
    public function toggle(Request $request, int $id): RedirectResponse
    {
        $solution = Solutions::where('id', $id)->firstOrFail();   // the usual visibility rules decide whether this person may see it
        $row = SavedSolution::query()->where(['user_id' => $request->user()->id, 'solution_id' => $solution->id])->first();

        if ($row === null) {
            SavedSolution::create(['user_id' => $request->user()->id, 'solution_id' => $solution->id, 'status' => SavedSolution::SAVED]);
            Toast::flash('Saved. Find it on your business knowledge page.');
        } else {
            $row->delete();
            Toast::flash('Removed from your saved solutions.');
        }

        return back();
    }

    /** Marks a saved solution done, or back to saved. The person decides; opening a page never does it. */
    public function done(Request $request, int $id): RedirectResponse
    {
        $row = SavedSolution::query()->where(['user_id' => $request->user()->id, 'solution_id' => $id])->firstOrFail();
        $isDone = $row->status === SavedSolution::DONE;
        $row->forceFill(['status' => $isDone ? SavedSolution::SAVED : SavedSolution::DONE, 'done_at' => $isDone ? null : now()])->save();
        Toast::flash($isDone ? 'Moved back to your saved list.' : 'Marked as done.');

        return back();
    }
}
