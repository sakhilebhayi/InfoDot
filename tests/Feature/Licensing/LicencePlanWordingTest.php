<?php

namespace Tests\Feature\Licensing;

use App\Http\Controllers\TeamLicencesController;
use App\Models\LicenceBatch;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\SellsInLiveMode;

/**
 * Refactoring Phase 3e: what each licence warning page says and refuses, read straight from the controller's plan,
 * pinned before plan() is split into one step per action. TeamLicencesScreensTest checks the pages; this checks every
 * sentence, the singular and plural forms, and the cases that are a 404.
 */
class LicencePlanWordingTest extends LicenceTestCase
{
    use SellsInLiveMode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->goLive();
        config([
            'licensing.finance_connected' => true, 'licensing.finance.url' => 'https://finance.example.test', 'licensing.finance.secret' => 'finance-secret-for-tests',
            'licensing.finance.cancel_enabled' => false, 'licensing.reminders.support_email' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function planFor(Team $team, string $action, array $input): array
    {
        $method = new ReflectionMethod(TeamLicencesController::class, 'plan');

        return $method->invoke(app(TeamLicencesController::class), Request::create('/plan', 'GET', $input), $team, $action);
    }

    /** @param  array<string, mixed>  $input */
    private function assertNotFound(Team $team, string $action, array $input): void
    {
        try {
            $this->planFor($team, $action, $input);
            $this->fail("$action must be a 404");
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);   // shown as a 404
        }
    }

    /** @param  array<string, mixed>  $plan */
    private function words(array $plan): array
    {
        $keys = ['title', 'done', 'button', 'danger', 'unavailable', 'quantity', 'terms'];

        return array_filter(array_merge(array_flip($keys), array_intersect_key($plan, array_flip($keys))), fn ($key) => array_key_exists($key, $plan), ARRAY_FILTER_USE_KEY);
    }

    private function date(LicenceBatch $batch, int $plusDays = 0): string
    {
        return $batch->period_end->copy()->addDays($plusDays)->timezone(config('app.timezone'))->format('j F Y');
    }

    public function test_taking_giving_and_moving_a_licence(): void
    {
        $team = $this->company();
        $member = $this->join($team);
        $other = $this->join($team);
        $t = $team->name;

        $release = $this->planFor($team, 'release', ['user' => $member->id]);
        $this->assertTrue($release['person']->is($member));
        $this->assertSame(['title' => "Take the licence from {$member->name}?", 'done' => "{$member->name} no longer holds a licence.", 'button' => 'Take the licence back', 'danger' => true, 'terms' => [
            "{$member->name} loses access to {$t} on InfoDot and on every platform it has switched on, straight away.",
            "Their account, their content and their place in {$t} stay as they are. Nothing is deleted.",
            'The licence becomes available. You can give it to someone else, or back to them, at any time.',
        ]], $this->words($release));

        $this->assertSame(['title' => "Give {$member->name} a licence?", 'done' => "{$member->name} holds a licence again.", 'button' => 'Give the licence', 'danger' => false, 'terms' => [
            "{$member->name} can use {$t} on InfoDot and on every platform it has switched on, straight away.",
            'There is no licence available right now, so this will be refused. Buy another, or take one back from someone first.',
        ]], $this->words($this->planFor($team, 'assign', ['user' => $member->id])));

        $move = $this->planFor($team, 'reassign', ['user' => $member->id, 'to' => $other->id]);
        $this->assertTrue($move['to']->is($other));
        $this->assertSame(['title' => "Move a licence from {$member->name} to {$other->name}?", 'done' => "The licence moved from {$member->name} to {$other->name}.", 'button' => 'Move the licence', 'danger' => true, 'terms' => [
            "{$member->name} loses access to {$t} on InfoDot and every platform it has switched on, straight away.",
            "{$other->name} gains that access, straight away.",
            'Both happen together or neither does. Nothing is charged and nothing is deleted.',
        ]], $this->words($move));

        $this->assertNotFound($team, 'reassign', ['user' => $member->id, 'to' => $member->id]);
        $this->assertNotFound($team, 'release', ['user' => User::factory()->create()->id]);
        $this->assertNotFound($team, 'transfer', ['user' => $member->id]);
    }

    public function test_giving_a_licence_says_when_one_is_free(): void
    {
        $team = $this->company();
        $member = $this->join($team);
        $this->paid($team, 2);

        $this->assertSame('This uses one of the licences you have available. Nothing is charged.', $this->planFor($team, 'assign', ['user' => $member->id])['terms'][1]);
    }

    public function test_reducing_that_leaves_one_person_without_a_licence_uses_the_singular(): void
    {
        $team = $this->company();
        $batch = $this->paid($team, 3);
        $this->join($team);
        $this->join($team);
        $last = $this->join($team);
        $at = $this->date($batch);

        $this->assertSame(['title' => 'Renew 3 licences as 2?', 'done' => "From {$at} this purchase renews with 2.", 'button' => 'Reduce at renewal', 'danger' => true, 'unavailable' => true, 'quantity' => 2, 'terms' => [
            "Nothing changes today. The 3 licences stay in force until {$at}, which is the end of what you have paid for.",
            "On {$at} this leaves 1 person without a licence. They keep it for another 14 days (until {$this->date($batch, 14)}) so you can buy more or choose who to take one from. After that, {$last->name} loses access. You can choose differently before then by taking a licence back from someone yourself.",
            'The owner and administrators never lose a licence. Nothing is deleted, and anyone who loses access can have it back by buying a licence.',
            'This cannot be done online yet, so nothing will be changed. To stop or reduce a purchase before its renewal, ask us.',
        ]], $this->words($this->planFor($team, 'reduce', ['batch' => $batch->uuid, 'quantity' => 2])));
    }

    public function test_reducing_that_leaves_several_without_a_licence_names_them_all(): void
    {
        $team = $this->company();
        $batch = $this->paid($team, 3);
        $this->join($team);
        $b = $this->join($team);
        $c = $this->join($team);

        $terms = $this->planFor($team, 'reduce', ['batch' => $batch->uuid, 'quantity' => 1])['terms'];
        $this->assertStringContainsString('this leaves 2 people without a licence', $terms[1]);
        $this->assertStringContainsString("After that, {$c->name} and {$b->name} lose access.", $terms[1]);
    }

    public function test_cancelling_when_nobody_loses_access_and_with_a_support_address_or_online(): void
    {
        $team = $this->company();
        $batch = $this->paid($team, 3);
        $at = $this->date($batch);
        config(['licensing.reminders.support_email' => 'help@example.test']);

        $this->assertSame(['title' => 'Stop these 3 licences renewing?', 'done' => "These licences stop renewing. They keep working until {$at}.", 'button' => 'Stop renewing', 'danger' => true, 'unavailable' => true, 'quantity' => 0, 'terms' => [
            "Nothing changes today. The 3 licences stay in force until {$at}, which is the end of what you have paid for.",
            'Everyone who holds a licence now is still covered afterwards, so nobody loses access.',
            'The owner and administrators never lose a licence. Nothing is deleted, and anyone who loses access can have it back by buying a licence.',
            'This cannot be done online yet, so nothing will be changed. To stop or reduce a purchase before its renewal, ask us at help@example.test.',
        ]], $this->words($this->planFor($team, 'cancel', ['batch' => $batch->uuid, 'quantity' => 2])));

        config(['licensing.finance.cancel_enabled' => true]);
        $online = $this->planFor($team, 'cancel', ['batch' => $batch->uuid]);
        $this->assertFalse($online['unavailable']);
        $this->assertSame([0, 1, 2], array_keys($online['terms']));
    }

    public function test_reducing_to_nothing_or_to_as_many_is_a_404(): void
    {
        $team = $this->company();
        $batch = $this->paid($team, 3);

        foreach ([0, -1, 3, 4] as $quantity) {
            $this->assertNotFound($team, 'reduce', ['batch' => $batch->uuid, 'quantity' => $quantity]);
        }
        $this->assertNotFound($team, 'reduce', ['batch' => $batch->uuid]);
        $this->assertNotFound($team, 'cancel', ['batch' => 'not-a-batch']);
        $this->assertNotFound($this->company(), 'cancel', ['batch' => $batch->uuid]);
    }

    public function test_closing_an_unpaid_purchase_and_never_a_paid_one(): void
    {
        $team = $this->company();
        $pending = $this->pending($team, 4);

        $this->assertSame(['title' => 'Close this unpaid purchase?', 'done' => 'The unpaid purchase was closed. Nothing was charged.', 'button' => 'Close the purchase', 'danger' => false, 'terms' => [
            'This purchase of 4 licences was started and has not been paid. It holds no licence and nobody\'s access changes.',
            'If you already paid and the confirmation is only late, do not close it: it activates by itself once the payment service confirms.',
        ]], $this->words($this->planFor($team, 'close', ['batch' => $pending->uuid])));

        $this->assertNotFound($team, 'close', ['batch' => $this->paid($team, 2)->uuid]);
    }
}
