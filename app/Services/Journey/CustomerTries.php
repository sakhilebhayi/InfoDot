<?php

namespace App\Services\Journey;

use App\Models\BusinessProcess;
use App\Models\CustomerTry;
use App\Models\Enquiry;
use App\Models\ProcessRun;
use App\Models\Team;
use App\Models\User;
use App\Services\Enquiries\SalesPipeline;
use App\Services\Processes\ProcessAccess;
use App\Support\Processes\CustomerMethods;
use App\Support\Processes\Rhythm;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Customer acquisition C3 (owner brief 2026-12-27), behind the find_customers switch: what a business plans when it tries a way of finding
 * customers, which possible sales it brought, and what came of it. Everyone who may see the run sees the plan and the figures, never the
 * people: those stay in the sales list, for whoever handles them.
 */
class CustomerTries
{
    /** A finished try can still be named as what brought somebody, for this many days. */
    private const STILL_BRINGS = 90;

    public function __construct(private FindCustomersFeature $feature, private ProcessAccess $access, private SalesPipeline $sales) {}

    /** Whether this process is a way of finding customers, and the switch is on. */
    public function isWay(BusinessProcess $process): bool
    {
        return $this->feature->available() && in_array($process->sourceTemplate?->slug, CustomerMethods::slugs(), true);
    }

    /** @return array{who: string|null, target: int|null, until: string|null, budget: int|null, changing?: string|null} */
    public static function plan(Request $request): array
    {
        $data = $request->validate([
            'who' => ['nullable', 'string', 'max:160'],
            'target' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'until' => ['nullable', 'date', 'after_or_equal:'.Rhythm::today()->toDateString()],
            'budget' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'changing' => ['nullable', 'string', 'max:300'],
        ], ['until.after_or_equal' => 'Choose today or a later date.'], ['who' => 'who it is for', 'target' => 'how many people', 'until' => 'the date', 'budget' => 'what you will spend', 'changing' => 'what you will change']);

        return ['who' => filled($data['who'] ?? null) ? trim($data['who']) : null, 'target' => self::number($data['target'] ?? null), 'until' => $data['until'] ?? null, 'budget' => self::number($data['budget'] ?? null),
            // Asked only when a way is tried again.
            ...($request->has('changing') ? ['changing' => filled($data['changing'] ?? null) ? trim($data['changing']) : null] : [])];
    }

    /** @param  array{who: string|null, target: int|null, until: string|null, budget: int|null, changing?: string|null}  $plan */
    public function savePlan(ProcessRun $run, array $plan): CustomerTry
    {
        return $this->write($run, $plan);
    }

    /** @param  array<string, int|float|null>  $figures  revenue only when the person may give it */
    public function saveFigures(ProcessRun $run, User $user, array $figures): CustomerTry
    {
        return $this->write($run, [...$figures, 'counted_by' => $user->id, 'counted_at' => now()]);
    }

    public function saveStop(ProcessRun $run, ?string $key): CustomerTry
    {
        return $this->write($run, ['stopped_at' => $key]);
    }

    /** The try a new run of this process follows on, when the address names one this person may see. Its date is over, so it is asked again. */
    public function before(BusinessProcess $process, User $user, mixed $again): ?CustomerTry
    {
        $run = is_string($again) && Str::isUuid($again) && $this->isWay($process) ? (new ProcessRun)->resolveRouteBinding($again) : null;

        if (! $run instanceof ProcessRun || (int) $run->process_id !== (int) $process->id || ! $this->access->canViewRun($user, $run)) {
            return null;
        }

        return new CustomerTry($run->customerTry?->only(['who', 'target', 'budget']) ?? []);
    }

    /** Whoever works with the whole process, also after the run is finished: what came of it is often known later. */
    public function mayCount(User $user, ProcessRun $run): bool
    {
        return $run->status !== ProcessRun::CANCELLED && $this->access->drafts($user, $run->process->team) && $this->access->canViewRun($user, $run);
    }

    /**
     * What the run's page shows about this try, or null when the process is not a way of finding customers.
     *
     * @return array{try: CustomerTry|null, mayPlan: bool, mayCount: bool, owner: bool, fromSales: array{interested: int, customers: int, revenue: int}|null, sales: bool}|null
     */
    public function card(ProcessRun $run, User $user): ?array
    {
        if (! $this->isWay($run->process)) {
            return null;
        }

        $try = CustomerTry::where('run_id', $run->id)->with('counter:id,name')->first();
        $owner = $this->access->approves($user, $run->process->team);

        return [
            'try' => $try,
            'mayPlan' => $this->access->canManageRun($user, $run),
            'mayCount' => $this->mayCount($user, $run),
            'owner' => $owner,
            'fromSales' => $owner && $this->sales->available() ? $this->fromSales($run) : null,
            'sales' => $this->sales->available(),
        ];
    }

    /**
     * The runs a possible sale can be said to come from by this person: the ones they may see that are open, or finished not long ago.
     *
     * @return Collection<int, string> id => what it is called
     */
    public function choices(Team $team, User $user): Collection
    {
        return $this->visible($team, $user)->mapWithKeys(fn (ProcessRun $run): array => [$run->id => $run->process->name.($run->label !== null ? ', '.$run->label : '')]);
    }

    /**
     * The ways this business is trying now.
     *
     * @return Collection<int, ProcessRun>
     */
    public function running(Team $team, User $user): Collection
    {
        return $this->visible($team, $user)->filter(fn (ProcessRun $run): bool => $run->isOpen())->values();
    }

    /** @return Collection<int, ProcessRun> newest first */
    private function visible(Team $team, User $user): Collection
    {
        if (! $this->feature->available()) {
            return collect();
        }

        return ProcessRun::where('team_id', $team->id)
            ->where(fn ($q) => $q->where('status', ProcessRun::OPEN)->orWhere(fn ($q) => $q->where('status', ProcessRun::DONE)->where('completed_at', '>=', now()->subDays(self::STILL_BRINGS))))
            ->whereHas('process.sourceTemplate', fn ($q) => $q->whereIn('slug', CustomerMethods::slugs()))
            ->with(['process.team', 'process.sourceTemplate:id,slug', 'customerTry'])->latest('id')->limit(50)->get()
            ->filter(fn (ProcessRun $run): bool => $this->access->canViewRun($user, $run))->values()->toBase();
    }

    /** @return array{interested: int, customers: int, revenue: int} what the sales list says this try brought */
    private function fromSales(ProcessRun $run): array
    {
        $row = Enquiry::where('team_id', $run->team_id)->where('brought_by_run_id', $run->id)->whereNotNull('sale_stage')->toBase()
            ->selectRaw('count(*) as n, sum(case when sale_stage = ? then 1 else 0 end) as won, sum(case when sale_stage = ? then coalesce(sale_value, 0) else 0 end) as total', [Enquiry::SALE_WON, Enquiry::SALE_WON])->first();

        return ['interested' => (int) ($row->n ?? 0), 'customers' => (int) ($row->won ?? 0), 'revenue' => (int) ($row->total ?? 0)];
    }

    /** @param  array<string, mixed>  $values */
    private function write(ProcessRun $run, array $values): CustomerTry
    {
        return CustomerTry::updateOrCreate(['run_id' => $run->id], ['team_id' => $run->team_id, 'slug' => (string) $run->process->sourceTemplate?->slug, ...$values]);
    }

    private static function number(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
