<?php

namespace App\Services\Results;

use App\Models\ProcessRun;
use App\Models\User;
use App\Services\Processes\ProcessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Guided onboarding G5: the Business Guide's help with the step a person is on. On the page of a piece of work, "I am stuck" is about its next
 * open step: their own first, otherwise the first one open. It offers what "it did not work" offers (HelpNow).
 *
 * @phpstan-import-type Offer from HelpNow
 */
class StepHelp
{
    public const QUESTION = 'I am stuck on this step';

    public const PAGE = 'business.processes.run';

    private const ACTIONS = [HelpNow::ANSWER => 'Read the answers', HelpNow::GUIDE => 'Read the guide', HelpNow::PROCESS => 'See the process', HelpNow::ASK => 'Write the question'];

    public function __construct(private DidItWorkFeature $feature, private ProcessAccess $access, private HelpNow $help) {}

    public function offered(?string $routeName): bool
    {
        return $routeName === self::PAGE && $this->feature->available();
    }

    /** @return list<array{kind: string, title: string, text: string, url: string, action: string}> */
    public function for(User $user, string $question, ?string $here): array
    {
        if ($here === null || ! $this->feature->available() || preg_match('/\b(stuck|this step|not work(ing)?|(did|does|is)n.?t work(ing)?)\b/i', $question) !== 1) {
            return [];
        }

        $run = $this->run($here);

        if ($run === null || ! $run->isOpen() || ! $this->access->canViewRun($user, $run)) {
            return [];
        }

        $open = $run->steps()->whereNull('done_at')->orderBy('position')->get();
        $step = $open->firstWhere('assignee_id', $user->id) ?? $open->first();

        return $step === null ? [] : array_map(fn (array $offer): array => [
            'kind' => $offer['kind'], 'title' => $offer['title'], 'url' => $offer['url'], 'action' => self::ACTIONS[$offer['kind']],
            'text' => 'For the step “'.$step->title.'”.',
        ], $this->help->forStep($step->setRelation('run', $run)));
    }

    /** The piece of work an address is about, when it is one and belongs to the business in the address. */
    private function run(string $here): ?ProcessRun
    {
        try {
            $route = Route::getRoutes()->match(Request::create($here));
        } catch (\Throwable) {
            return null;
        }

        if ($route->getName() !== self::PAGE) {
            return null;
        }

        $run = (new ProcessRun)->resolveRouteBinding((string) $route->parameter('run'));

        // The address must be the one this work has, so the business in it is the one it belongs to.
        return $run instanceof ProcessRun && parse_url(route(self::PAGE, [$run->process->team, $run]), PHP_URL_PATH) === parse_url($here, PHP_URL_PATH) ? $run : null;
    }
}
