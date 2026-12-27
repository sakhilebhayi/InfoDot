<?php

namespace Tests\Feature\Controllers;

use App\Models\BusinessCollection;
use App\Models\BusinessCollectionItem;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refactoring Phase 5b: pins BusinessCollectionController (the list page, saving into an existing or new collection,
 * the collection and item caps, taking a business out, renaming, deleting, and the owner-only 404s).
 */
class BusinessCollectionControllerPinTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $visitor;

    private Team $acme;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->visitor = User::factory()->withPersonalTeam()->create();
        $this->acme = $this->business('Acme Boreholes', 'public');
    }

    private function business(string $name, string $visibility): Team
    {
        $team = Team::forceCreate(['user_id' => $this->owner->id, 'name' => $name, 'personal_team' => false]);
        $team->profileOrNew()->forceFill(['visibility' => $visibility, 'description' => 'A business called '.$name.'.'])->save();

        return $team;
    }

    private function collectionFor(User $user, string $name): BusinessCollection
    {
        $collection = new BusinessCollection(['name' => $name]);
        $collection->user_id = $user->id;
        $collection->save();

        return $collection;
    }

    public function test_index_shows_the_empty_state_when_the_person_has_no_collections(): void
    {
        $this->actingAs($this->visitor)->get('/collections')->assertOk()->assertSee('No collections yet');
    }

    public function test_index_lists_only_the_persons_own_collections_with_item_counts(): void
    {
        $mine = $this->collectionFor($this->visitor, 'Suppliers');
        $mine->items()->create(['team_id' => $this->acme->id]);
        $this->collectionFor($this->owner, 'Owner secret list');

        $this->actingAs($this->visitor)->get('/collections')->assertOk()
            ->assertSee('Suppliers')->assertSee('1 business')
            ->assertDontSee('Owner secret list');
    }

    public function test_save_into_a_new_collection_creates_it_and_flashes_the_name(): void
    {
        $this->actingAs($this->visitor)->from('/business/'.$this->acme->uuid)
            ->post('/business/'.$this->acme->uuid.'/save', ['new_name' => '  Contractors  ', 'note' => 'Quoted in March'])
            ->assertRedirect('/business/'.$this->acme->uuid)
            ->assertSessionHas('status', 'Acme Boreholes is in “Contractors”.');

        $collection = BusinessCollection::sole();
        $this->assertSame('Contractors', $collection->name);
        $this->assertSame($this->visitor->id, $collection->user_id);
        $this->assertSame('Quoted in March', $collection->items()->sole()->note);
    }

    public function test_save_with_an_existing_name_reuses_that_collection_and_updates_the_note(): void
    {
        $existing = $this->collectionFor($this->visitor, 'Contractors');
        $existing->items()->create(['team_id' => $this->acme->id, 'note' => 'old note']);

        $this->actingAs($this->visitor)->post('/business/'.$this->acme->uuid.'/save', ['new_name' => 'Contractors', 'note' => 'new note'])
            ->assertRedirect()->assertSessionHas('status', 'Acme Boreholes is in “Contractors”.');

        $this->assertSame(1, BusinessCollection::count());
        $this->assertSame('new note', $existing->items()->sole()->note);
    }

    public function test_save_into_an_existing_collection_by_id(): void
    {
        $existing = $this->collectionFor($this->visitor, 'Suppliers');

        $this->actingAs($this->visitor)->post('/business/'.$this->acme->uuid.'/save', ['collection_id' => $existing->id])
            ->assertRedirect()->assertSessionHas('status', 'Acme Boreholes is in “Suppliers”.');

        $item = $existing->items()->sole();
        $this->assertSame($this->acme->id, $item->team_id);
        $this->assertNull($item->note);
    }

    public function test_save_into_someone_elses_collection_is_not_found(): void
    {
        $theirs = $this->collectionFor($this->owner, 'Owner list');

        $this->actingAs($this->visitor)->post('/business/'.$this->acme->uuid.'/save', ['collection_id' => $theirs->id])->assertNotFound();
        $this->assertSame(0, BusinessCollectionItem::count());
    }

    public function test_save_needs_a_new_name_when_no_collection_is_chosen(): void
    {
        $this->actingAs($this->visitor)->post('/business/'.$this->acme->uuid.'/save', [])->assertSessionHasErrors(['new_name']);
        $this->actingAs($this->visitor)->post('/business/'.$this->acme->uuid.'/save', ['new_name' => 'A'])->assertSessionHasErrors(['new_name']);
        $this->actingAs($this->visitor)->post('/business/'.$this->acme->uuid.'/save', ['new_name' => 'Good name', 'note' => str_repeat('x', 301)])->assertSessionHasErrors(['note']);
        $this->assertSame(0, BusinessCollection::count());
    }

    public function test_save_refuses_a_twenty_first_collection(): void
    {
        foreach (range(1, 20) as $n) {
            $this->collectionFor($this->visitor, 'List '.$n);
        }

        $this->actingAs($this->visitor)->postJson('/business/'.$this->acme->uuid.'/save', ['new_name' => 'One more'])
            ->assertStatus(422)->assertJson(['message' => 'You can keep up to 20 collections.']);
        $this->assertSame(20, BusinessCollection::count());
    }

    public function test_save_refuses_a_two_hundred_and_first_business_in_a_collection(): void
    {
        $full = $this->collectionFor($this->visitor, 'Full');
        foreach (range(1, 200) as $n) {
            $team = Team::forceCreate(['user_id' => $this->owner->id, 'name' => 'Filler '.$n, 'personal_team' => false]);
            $full->items()->create(['team_id' => $team->id]);
        }

        $this->actingAs($this->visitor)->postJson('/business/'.$this->acme->uuid.'/save', ['collection_id' => $full->id])
            ->assertStatus(422)->assertJson(['message' => 'A collection holds up to 200 businesses.']);
        $this->assertFalse($full->items()->where('team_id', $this->acme->id)->exists());
    }

    public function test_save_of_a_personal_team_is_not_found(): void
    {
        $personal = $this->owner->personalTeam();

        $this->actingAs($this->visitor)->post('/business/'.$personal->uuid.'/save', ['new_name' => 'Anything'])->assertNotFound();
    }

    public function test_remove_takes_the_item_out_and_flashes_the_collection_name(): void
    {
        $collection = $this->collectionFor($this->visitor, 'Suppliers');
        $item = $collection->items()->create(['team_id' => $this->acme->id]);

        $this->actingAs($this->visitor)->from('/collections/'.$collection->id)
            ->delete('/collections/'.$collection->id.'/items/'.$item->id)
            ->assertRedirect('/collections/'.$collection->id)
            ->assertSessionHas('status', 'Taken out of “Suppliers”.');
        $this->assertModelMissing($item);
        $this->assertModelExists($this->acme);
    }

    public function test_remove_of_an_item_from_another_collection_is_not_found(): void
    {
        $mine = $this->collectionFor($this->visitor, 'Mine');
        $other = $this->collectionFor($this->visitor, 'Other');
        $item = $other->items()->create(['team_id' => $this->acme->id]);

        $this->actingAs($this->visitor)->delete('/collections/'.$mine->id.'/items/'.$item->id)->assertNotFound();
        $this->assertModelExists($item);
    }

    public function test_remove_from_someone_elses_collection_is_not_found(): void
    {
        $theirs = $this->collectionFor($this->owner, 'Owner list');
        $item = $theirs->items()->create(['team_id' => $this->acme->id]);

        $this->actingAs($this->visitor)->delete('/collections/'.$theirs->id.'/items/'.$item->id)->assertNotFound();
        $this->assertModelExists($item);
    }

    public function test_update_renames_and_flashes_renamed(): void
    {
        $collection = $this->collectionFor($this->visitor, 'Old');

        $this->actingAs($this->visitor)->from('/collections/'.$collection->id)
            ->post('/collections/'.$collection->id, ['name' => 'New name'])
            ->assertRedirect('/collections/'.$collection->id)
            ->assertSessionHas('status', 'Renamed.');
        $this->assertSame('New name', $collection->fresh()->name);
    }

    public function test_update_validates_the_name(): void
    {
        $collection = $this->collectionFor($this->visitor, 'Old');

        $this->actingAs($this->visitor)->post('/collections/'.$collection->id, ['name' => ''])->assertSessionHasErrors(['name']);
        $this->actingAs($this->visitor)->post('/collections/'.$collection->id, ['name' => 'x'])->assertSessionHasErrors(['name']);
        $this->actingAs($this->visitor)->post('/collections/'.$collection->id, ['name' => str_repeat('x', 81)])->assertSessionHasErrors(['name']);
        $this->assertSame('Old', $collection->fresh()->name);
    }

    public function test_update_of_someone_elses_collection_is_not_found(): void
    {
        $theirs = $this->collectionFor($this->owner, 'Owner list');

        $this->actingAs($this->visitor)->post('/collections/'.$theirs->id, ['name' => 'Hijacked'])->assertNotFound();
        $this->assertSame('Owner list', $theirs->fresh()->name);
    }

    public function test_destroy_redirects_to_the_list_with_the_reassurance(): void
    {
        $collection = $this->collectionFor($this->visitor, 'Gone');
        $collection->items()->create(['team_id' => $this->acme->id]);

        $this->actingAs($this->visitor)->delete('/collections/'.$collection->id)
            ->assertRedirect(route('collections'))
            ->assertSessionHas('status', 'Collection deleted. The businesses in it are not affected.');
        $this->assertModelMissing($collection);
        $this->assertModelExists($this->acme);
    }

    public function test_show_of_an_unknown_collection_is_not_found(): void
    {
        $this->actingAs($this->visitor)->get('/collections/999999')->assertNotFound();
    }
}
