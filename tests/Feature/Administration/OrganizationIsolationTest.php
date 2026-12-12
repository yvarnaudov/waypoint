<?php

namespace Tests\Feature\Administration;

use App\Enums\Role;
use App\Models\Competition;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

/** On a multi-tenant site an organizer of one organization never reaches the races or people of another. */
class OrganizationIsolationTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private Organization $ours;

    private Organization $theirs;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.multi' => true]);
        $this->ours = Organization::factory()->create(['name' => 'Ours']);
        $this->theirs = Organization::factory()->create(['name' => 'Theirs']);
    }

    private function asOrganizer(?User $organizer = null): static
    {
        return $this->actingAs($organizer ?? User::factory()->organizer($this->ours)->create())
            ->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    private function theirCompetition(array $state = []): Competition
    {
        return $this->competition(['organization_id' => $this->theirs->id, 'name' => 'Their race', ...$state]);
    }

    /** @return array<string, array{0: string, 1: string}> method and path, `{c}` standing for the competition id */
    public static function competitionEndpoints(): array
    {
        return [
            'edit' => ['get', '/en/administration/competitions/{c}/edit'],
            'update' => ['put', '/en/administration/competitions/{c}'],
            'copy' => ['post', '/en/administration/competitions/{c}/copy'],
            'delete' => ['delete', '/en/administration/competitions/{c}'],
            'guest join' => ['put', '/en/administration/competitions/{c}/guest-join'],
            'qr sheet' => ['get', '/en/administration/competitions/{c}/qr-sheet'],
            'race control' => ['get', '/en/administration/competitions/{c}/race-control'],
            'add competitor' => ['post', '/en/administration/competitions/{c}/competitors'],
            'status' => ['put', '/en/competitions/{c}/status'],
        ];
    }

    #[DataProvider('competitionEndpoints')]
    public function test_organizers_are_refused_on_competitions_of_another_organization(string $method, string $path): void
    {
        $competition = $this->theirCompetition();

        $this->asOrganizer()->json($method, str_replace('{c}', $competition->id, $path), ['action' => 'disable', 'status' => 'finished'])
            ->assertForbidden();

        $this->assertModelExists($competition);
    }

    public function test_organizers_cannot_correct_runs_of_another_organization(): void
    {
        $competition = $this->theirCompetition();
        $runner = $this->registered($competition, User::factory()->inOrganization($this->theirs)->create());
        $this->startRun($runner, $competition);
        $run = $runner->runs()->firstOrFail();

        $this->asOrganizer()->postJson("/en/administration/runs/{$run->id}/finish", ['note' => 'Done'])->assertForbidden();

        $this->assertNull($run->fresh()->finished_at);
    }

    public function test_the_competition_list_shows_only_the_organization_being_worked_in(): void
    {
        $this->competition(['organization_id' => $this->ours->id, 'name' => 'Our race']);
        $this->theirCompetition();

        $this->asOrganizer()->get('/en/administration/competitions')->assertInertia(fn (Assert $p) => $p
            ->has('competitions.data', 1)
            ->where('competitions.data.0.name', 'Our race'));
    }

    public function test_a_new_competition_belongs_to_the_organization_being_worked_in(): void
    {
        $this->asOrganizer()->post('/en/administration/competitions', [
            'name' => 'Spring cup',
            'date' => '2026-12-01T10:00:00+02:00',
            'type' => 'sequential',
            'start_mode' => 'per_runner',
            'location_visibility' => 'with_clue',
            'location_penalty_percent' => 50,
            'checkpoints' => [['name' => 'Old oak', 'lat' => 42.1, 'lon' => 25.2]],
        ])->assertRedirect();

        $this->assertSame($this->ours->id, Competition::sole()->organization_id);
    }

    public function test_user_list_and_search_show_only_members_of_the_organization(): void
    {
        User::factory()->inOrganization($this->ours)->create(['name' => 'Qwzx Ours']);
        User::factory()->inOrganization($this->theirs)->create(['name' => 'Qwzx Theirs']);

        $this->asOrganizer()->get('/en/administration/users?search=qwzx')->assertInertia(fn (Assert $p) => $p
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Qwzx Ours'));

        $this->asOrganizer()->getJson('/en/administration/users/search?q=qwzx')
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Qwzx Ours');
    }

    public function test_organizers_cannot_edit_or_issue_login_codes_for_members_of_another_organization(): void
    {
        $stranger = User::factory()->inOrganization($this->theirs)->create();

        $this->asOrganizer()->get("/en/administration/users/{$stranger->id}/edit")->assertForbidden();
        $this->asOrganizer()->postJson("/en/users/{$stranger->id}/login-tokens")->assertForbidden();
        $this->asOrganizer()->postJson('/en/administration/login-cards', ['user_ids' => [$stranger->id]])
            ->assertJsonValidationErrors(['user_ids' => 'You cannot issue login cards for these accounts.']);
    }

    public function test_a_runner_who_administers_another_organization_cannot_be_taken_over(): void
    {
        // A competitor here, but an administrator there: a login QR minted here would open their other organization.
        $runner = User::factory()->administrator($this->theirs)->create();
        $runner->organizations()->attach($this->ours, ['role' => Role::Competitor]);

        $this->asOrganizer()->postJson("/en/users/{$runner->id}/login-tokens")->assertForbidden();
        $this->asOrganizer()->deleteJson("/en/administration/users/{$runner->id}")->assertForbidden();

        $this->assertNotSoftDeleted($runner);
    }

    public function test_only_members_of_the_organization_can_be_added_to_its_race(): void
    {
        $competition = $this->competition(['organization_id' => $this->ours->id], status: 'active');
        $stranger = User::factory()->inOrganization($this->theirs)->create();

        $this->asOrganizer()->postJson("/en/administration/competitions/{$competition->id}/competitors", ['user_id' => $stranger->id])
            ->assertJsonValidationErrors('user_id');

        $this->assertDatabaseMissing('competitors', ['user_id' => $stranger->id]);
    }

    public function test_runners_do_not_see_competitions_of_organizations_they_do_not_belong_to(): void
    {
        $this->competition(['organization_id' => $this->ours->id, 'name' => 'Our race']);
        $theirs = $this->theirCompetition();
        $runner = User::factory()->inOrganization($this->ours)->create();

        $this->actingAs($runner)->get('/en/competitions')->assertInertia(fn (Assert $p) => $p
            ->has('competitions.data', 1)
            ->where('competitions.data.0.name', 'Our race'));
        $this->actingAs($runner)->get("/en/competitions/{$theirs->id}")->assertNotFound();
    }

    public function test_runners_see_the_races_of_every_organization_they_belong_to(): void
    {
        $this->competition(['organization_id' => $this->ours->id, 'name' => 'Our race']);
        $this->theirCompetition();
        $runner = User::factory()->inOrganization($this->ours)->create();
        $runner->organizations()->attach($this->theirs, ['role' => Role::Competitor]);

        $this->actingAs($runner)->get('/en/competitions')->assertInertia(fn (Assert $p) => $p->has('competitions.data', 2));
    }
}
