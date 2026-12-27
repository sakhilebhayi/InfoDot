<?php

namespace App\Http\Controllers\Questions;

use App\Events\Knowledge\QuestionSubmitted;
use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Questions;
use App\Models\Topic;
use App\Services\Attachments\AttachmentService;
use App\Services\Journey\StuckQuestions;
use App\Services\Knowledge\MentionService;
use App\Services\Knowledge\TopicService;
use App\Support\Industry;
use App\Support\Input;
use App\Support\Knowledge\LinkedContent;
use App\Support\KnowledgePreview;
use App\Support\QuestionViews;
use App\Support\Related;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The questions pages: the list, the form to ask one, saving it with its topics, attachments and mentions, and a single question with its answers.
 */
class QuestionsController extends Controller
{
    /** The list pages show the latest this many and say so; narrowing by topic reaches the rest. Unbounded, they grew with the table. */
    private const LIST_LIMIT = 200;

    public function index(Request $request, TopicService $topics)
    {
        // ?topic=slug narrows the list; ?topic=none shows what has no topic yet. An unknown slug is simply an empty list.
        $slug = trim(Input::text($request->query('topic', '')));
        $untagged = $slug === 'none';
        $topic = $slug !== '' && ! $untagged ? Topic::where('slug', $slug)->first() : null;

        $has = trim(Input::text($request->query('has', '')));

        $questions = Questions::withCount(['likes', 'comments', 'answers' => fn ($q) => $q->where('status', Answer::PUBLISHED)])
            ->withAttachmentCounts()
            ->with(['user', 'team', 'topics'])
            ->when($untagged, fn ($q) => $q->untagged())
            ->when($slug !== '' && ! $untagged, fn ($q) => $topic ? $q->inTopic($topic) : $q->whereRaw('0 = 1'))
            ->when($has !== '', fn ($q) => $q->hasAttachmentKind($has))
            ->latest()
            ->limit(self::LIST_LIMIT)
            ->get();

        return view('questions.index', [
            'questions' => $questions,
            'limited' => $questions->count() >= self::LIST_LIMIT,
            'industry' => Industry::for(auth()->user()->currentTeam),
            'topicChoices' => $topics->choices(),
            'activeTopic' => $topic,
            'filterSlug' => $slug,
            'filterHas' => $has,
        ]);
    }

    public function seek(Request $request, TopicService $topics)
    {
        $choices = $topics->choices();
        $preselected = $choices->firstWhere('slug', Input::text($request->query('topic')));
        // Phase C4: asked from a process step, the form starts filled from the process and the step, and is public by default.
        $step = app(StuckQuestions::class)->step($request->query('step'), $request->user());

        return view('questions.seek', [
            'stuckStep' => $step,
            'stuckDraft' => $step ? app(StuckQuestions::class)->draft($step) : null,
            'stuckWritten' => $step ? app(StuckQuestions::class)->written($step) : collect(),
            'industry' => Industry::for(auth()->user()->currentTeam),
            'topicChoices' => $choices,
            'preselectedTopic' => $preselected?->id,
        ]);
    }

    public function view($qid, TopicService $topics)
    {
        $reader = auth()->user();
        $question = Questions::where('id', $qid)->with(['topics', 'attachments', 'mentions.mentionedUser', 'mentions.mentionedTeam'])->first();

        // The knowledge centre's "Most read" rests on this count: public questions only, no reader details kept.
        app(QuestionViews::class)->count($question, request());

        // A signed-out visitor is given the preview and the way in; reading needs an account.
        if ($door = KnowledgePreview::door($reader, $question)) {
            return $door;
        }

        // Not found, not forbidden: do not reveal that another company's question exists.
        abort_if($question === null, 404);

        $linked = app(LinkedContent::class)->question($question);

        return view('questions.view', [
            'question' => $question,
            'linked' => $linked,
            // Phase C4: the process step it was asked from, shown only to people in that step's company.
            'fromStep' => app(StuckQuestions::class)->step($question->process_run_step_id, $reader),
            // The questions the library names; word matching only when it names none (a question a person asked).
            'related' => $linked['questions']->isNotEmpty() ? $linked['questions'] : Related::questions($question),
            // Only a moderator who may correct this one is given the list to pick from.
            'topicChoices' => $topics->canCorrect($question, $reader) ? $topics->choicesFor($question) : null,
        ]);
    }

    public function add_question(Request $request, TopicService $topics, AttachmentService $attachments)
    {
        $request->validate(
            [ // 1st array is field rules
                'question' => 'required|min:3|max:255',
                'description' => 'required|min:3|max:20000',
                'publish' => 'nullable|boolean',
                'mentions' => 'nullable|string|max:2000',
                'step' => 'nullable|integer',
            ] + TopicService::rules() + AttachmentService::rules(),
            [ // 2nd array is the rules custom message
                'required' => 'The :attribute field is mandatory.',
            ] + TopicService::messages());

        $question = new Questions;

        $question->user_id = auth()->user()->id;
        $question->team_id = auth()->user()->current_team_id;
        $question->visibility = $request->boolean('publish') ? Questions::VISIBILITY_PUBLIC : Questions::VISIBILITY_COMPANY;
        $question->question = $request->input('question');
        $question->description = $request->input('description');
        // Phase C4: a question asked from a process step keeps the step, if the person may see it.
        $question->process_run_step_id = app(StuckQuestions::class)->step($request->input('step'), $request->user())?->id;

        $mentionItems = MentionService::parsePayload($request->input('mentions'));

        DB::transaction(function () use ($question, $request, $topics, $attachments, $mentionItems) {
            $question->save();
            $topics->file($question, $request->input('topics'));
            $attachments->bind($request->input('attachments', []) ?: [], $question, $request->user());
            app(MentionService::class)->record($question, $request->user(), $mentionItems);
        });

        event(new QuestionSubmitted('infodot:question:'.$question->id, [
            'question_id' => $question->id,
            'author_uuid' => auth()->user()->uuid,
            'tenant_team_id' => $question->team_id,
            'visibility' => $question->visibility,
        ]));

        // Nothing but a short message goes into the session. This used to flash `Questions::all()`: the session payload column is
        // TEXT (about 64 KB), so once enough long questions existed, saving the session failed after the question was already stored.
        return redirect('questions')->with('status', 'Your question was posted.');
    }
}
