<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MemberFollowUp;
use App\Models\User;
use App\Services\Manage\Attention;
use App\Services\Manage\ManageFeature;
use App\Services\Manage\Members;
use App\Services\Manage\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Managing InfoDot itself (owner brief, 2027-01-01): how it is doing, what needs attention, who to follow up. For the official account alone;
 * anybody else is told there is no such page.
 *
 * @phpstan-import-type Member from Members
 */
class ManageController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private readonly ManageFeature $feature, private readonly Members $members, private readonly Attention $attention, private readonly Today $today) {}

    public function show(Request $request): View
    {
        $this->allow($request);

        $members = $this->members->all();
        $yours = $this->attention->forYou($members)->pluck('id')->flip();
        $open = $members->where('stage', '!=', 'going');
        $lists = ['everyone' => ['Everyone', $open], 'yours' => ['Waiting for you', $open->filter(fn (array $m) => $yours->has($m['id']))]];
        foreach (array_diff_key(Members::STAGES, ['going' => 0]) as $stage => $label) {
            $lists[$stage] = [$label, $open->where('stage', $stage)];
        }
        $lists['away'] = ['Not been back', $members->where('came_back', '===', false)];

        $show = array_key_exists((string) $request->query('show'), $lists) ? (string) $request->query('show') : 'everyone';

        return view('admin.manage.show', [
            'today' => $this->today->for($members, $yours->count()),
            'facts' => $this->today->facts($members),
            'advice' => $this->attention->for($members),
            'journey' => $this->members->journey($members),
            'filters' => collect($lists)->map(fn (array $l) => ['label' => $l[0], 'n' => $l[1]->count()])->filter(fn (array $l, string $key) => $l['n'] > 0 || $key === $show || $key === 'everyone')->all(),
            'show' => $show,
            'people' => $this->page($lists[$show][1]->sortBy(fn (array $m) => $yours->has($m['id']) ? 0 : 1)->values(), $request),
        ]);
    }

    public function decide(Request $request, int $user): RedirectResponse
    {
        $this->allow($request);
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(MemberFollowUp::STATUSES))],
            'show' => ['nullable', 'string', 'max:20'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        // The stage is read from where the member is now, never taken from the form.
        $member = $this->members->all()->firstWhere('id', $user);
        abort_if($member === null, 404);

        if ($member['status'] !== $data['status']) {
            MemberFollowUp::create(['user_id' => $user, 'stage' => $member['stage'], 'status' => $data['status'], 'set_by' => $request->user()->id]);
        }

        return redirect()->to(route('admin.manage', array_filter(['show' => $data['show'] ?? null, 'page' => $data['page'] ?? null])).'#people')
            ->with('status', $member['name'].' is set to “'.MemberFollowUp::STATUSES[$data['status']].'”.');
    }

    private function allow(Request $request): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->feature->opensFor($user), 404);
    }

    /**
     * @param  Collection<int, covariant Member>  $people
     * @return LengthAwarePaginator<int, Member>
     */
    private function page(Collection $people, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', '1'));

        return (new LengthAwarePaginator($people->forPage($page, self::PER_PAGE)->values(), $people->count(), self::PER_PAGE, $page, ['path' => route('admin.manage')]))
            ->appends($request->only('show'))->fragment('people');
    }
}
