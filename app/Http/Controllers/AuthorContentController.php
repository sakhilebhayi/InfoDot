<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Questions;
use App\Models\Solutions;
use App\Services\Knowledge\AuthorContent;
use App\Services\Knowledge\ModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Edit, withdraw and bring back one's own question, answer or solution (R-79 INF-FUN-001). The rules, and InfoDot's last say, are in AuthorContent. */
class AuthorContentController extends Controller
{
    public function __construct(private readonly ModerationService $moderation, private readonly AuthorContent $content) {}

    public function edit(Request $request, string $kind, int $id): View|RedirectResponse
    {
        $item = $this->moderation->find($kind, $id);
        $why = $this->content->refusal($item, $request->user(), 'edit');

        if ($why !== null) {
            return redirect($this->home($item))->with('content-error', $why);
        }

        return view('content.edit', ['item' => $item, 'kind' => $kind, 'fields' => array_keys(AuthorContent::FIELDS[$kind]), 'back' => $this->home($item)]);
    }

    public function update(Request $request, string $kind, int $id): RedirectResponse
    {
        $item = $this->moderation->find($kind, $id);
        $data = $request->validate(AuthorContent::FIELDS[$kind]);

        $changed = $this->content->edit($item, $request->user(), $data);

        return redirect($this->home($item))->with('content-status', $changed ? 'Your changes are saved. The page now shows that it was edited.' : 'Nothing was different, so nothing changed.');
    }

    public function withdraw(Request $request, string $kind, int $id): RedirectResponse
    {
        $item = $this->moderation->find($kind, $id);
        $this->content->withdraw($item, $request->user());

        return redirect($this->home($item))->with('content-status', 'Withdrawn. Only you and moderators can see it now. You can bring it back at any time unless a moderator decides otherwise.');
    }

    public function reinstate(Request $request, string $kind, int $id): RedirectResponse
    {
        $item = $this->moderation->find($kind, $id);
        $this->content->reinstate($item, $request->user());

        return redirect($this->home($item))->with('content-status', 'It is visible again.');
    }

    private function home(Questions|Answer|Solutions $item): string
    {
        return match (true) {
            $item instanceof Questions => route('questions.view', ['qid' => $item->id]),
            $item instanceof Answer => route('questions.view', ['qid' => $item->question_id]).'#answer-'.$item->id,
            default => route('solutions.view', ['id' => $item->id]),
        };
    }
}
