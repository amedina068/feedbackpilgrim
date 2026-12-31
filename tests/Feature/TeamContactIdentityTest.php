<?php

namespace Tests\Feature;

use App\Http\Middleware\EndContactImpersonation;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Post;
use App\Models\Testimonial;
use App\Models\User;
use App\Support\WidgetContactToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A team contact (a contact with a `user_id`) is the public identity of one
 * user. No other user of the project acts as that person. A user who loses the
 * access to the project also loses each link and session that the user made.
 */
class TeamContactIdentityTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $owner;

    private User $member;

    private Contact $ownerContact;

    private Contact $customer;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->owner = $this->teamUser('Olivia Owner', 'owner@example.com');
        $this->owner->forceFill(['is_owner' => true])->save();
        $this->member = $this->teamUser('Max Member', 'member@example.com');
        $this->ownerContact = $this->owner->adminContactFor($this->client);
        $this->customer = Contact::factory()->create([
            'client_id' => $this->client->id,
            'name' => 'Carla Customer',
            'email' => 'customer@example.com',
        ]);
        $this->post = Post::factory()->create([
            'client_id' => $this->client->id,
            'contact_id' => $this->customer->id,
            'published_at' => now(),
        ]);
    }

    private function teamUser(string $name, string $email): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email]);
        $user->clients()->attach($this->client);
        $user->adminContactFor($this->client);

        return $user;
    }

    private function publicUrl(string $path): string
    {
        return $this->client->public_site.$path;
    }

    /** The next request authenticates from scratch, in a browser with no cookies. */
    private function newBrowser(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();
    }

    private function apiAs(User $user): static
    {
        $this->newBrowser();
        $token = $user->createToken('api', ['*']);
        $token->accessToken->forceFill(['client_id' => $this->client->id])->save();

        return $this->withToken($token->plainTextToken);
    }

    private function impersonationLink(User $user, Contact $contact): string
    {
        $link = (string) $this->actingAs($user)
            ->post(config('app.url')."/contacts/{$contact->id}/impersonate")
            ->assertRedirect()
            ->headers->get('Location');
        $this->newBrowser();

        return $link;
    }

    private function comment(): TestResponse
    {
        return $this->post($this->publicUrl('/comments'), [
            'model_type' => Post::class,
            'model_id' => $this->post->id,
            'content' => 'Hello from the public site',
        ]);
    }

    // ------------------------------------------------------------ the dashboard link

    public function test_a_member_cannot_open_the_public_site_as_the_owner(): void
    {
        $this->actingAs($this->member)
            ->post("/contacts/{$this->ownerContact->id}/impersonate")
            ->assertForbidden();

        $this->get("/contacts/{$this->ownerContact->id}")
            ->assertOk()
            ->assertDontSee('View site as contact');
    }

    public function test_a_member_can_open_the_public_site_as_a_customer_and_as_themself(): void
    {
        $this->actingAs($this->member)
            ->get("/contacts/{$this->customer->id}")
            ->assertOk()
            ->assertSee('View site as contact');

        foreach ([$this->customer, $this->member->adminContactFor($this->client)] as $contact) {
            $this->get($this->impersonationLink($this->member, $contact))->assertRedirect('/posts');
            $this->assertAuthenticatedAs($contact, 'contact');
            $this->newBrowser();
        }
    }

    // ------------------------------------------------------------ the init API

    public function test_the_init_api_gives_a_member_no_sign_in_link_for_the_owner(): void
    {
        $this->apiAs($this->member)
            ->postJson('/api/public/v1/init', ['contact' => ['email' => 'Owner@Example.com', 'name' => 'Changed', 'mrr' => 9]])
            ->assertOk()
            ->assertExactJson(['auth_url' => $this->publicUrl('/posts')]);

        $contact = $this->ownerContact->fresh();
        $this->assertSame('Olivia Owner', $contact->name);
        $this->assertEquals(9, $contact->mrr);
    }

    public function test_the_init_api_signs_in_a_customer_and_the_user_of_the_token(): void
    {
        foreach (['customer@example.com' => $this->customer, 'owner@example.com' => $this->ownerContact] as $email => $contact) {
            $link = $this->apiAs($this->owner)
                ->postJson('/api/public/v1/init', ['contact' => ['email' => $email]])
                ->assertOk()
                ->json('auth_url');

            $this->newBrowser();
            $this->get($link)->assertRedirect('/posts');
            $this->assertAuthenticatedAs($contact, 'contact');
        }
    }

    // ------------------------------------------------------------ links and sessions after the access ends

    /** @return array<string, array{string}> */
    public static function waysToLoseAccess(): array
    {
        return ['deactivated' => ['deactivate'], 'removed from the project' => ['remove'], 'deleted' => ['delete']];
    }

    private function endAccessOf(User $user, string $way): void
    {
        match ($way) {
            'deactivate' => $user->deactivate(),
            'remove' => $user->clients()->detach($this->client),
            'delete' => $user->delete(),
        };
    }

    #[DataProvider('waysToLoseAccess')]
    public function test_the_saved_links_of_a_member_stop(string $way): void
    {
        $links = [
            $this->impersonationLink($this->member, $this->customer),
            $this->apiAs($this->member)
                ->postJson('/api/public/v1/init', ['contact' => ['email' => 'customer@example.com']])
                ->json('auth_url'),
        ];
        $this->endAccessOf($this->member, $way);

        foreach ($links as $link) {
            $this->newBrowser();
            $this->get($link)->assertRedirect('/posts')->assertSessionHas('info');
            $this->assertGuest('contact');
        }
    }

    #[DataProvider('waysToLoseAccess')]
    public function test_an_open_session_as_a_customer_ends(string $way): void
    {
        $this->get($this->impersonationLink($this->member, $this->customer))
            ->assertCookieMissing(Auth::guard('contact')->getRecallerName());
        $this->comment();
        $this->assertDatabaseCount('comments', 1);

        $this->endAccessOf($this->member, $way);
        $this->app['auth']->forgetGuards();

        $this->comment();
        $this->assertDatabaseCount('comments', 1);
        $this->assertGuest('contact');
    }

    #[DataProvider('waysToLoseAccess')]
    public function test_the_team_contact_of_a_user_without_access_cannot_sign_in(string $way): void
    {
        $contact = $this->member->adminContactFor($this->client);
        $link = $contact->generateAuthUrl();
        $this->endAccessOf($this->member, $way);

        $this->get($link);
        $this->assertGuest('contact');

        $this->withSession([Auth::guard('contact')->getName() => $contact->id])
            ->get($this->publicUrl('/posts/create'))
            ->assertRedirect();
        $this->assertGuest('contact');
    }

    public function test_the_session_of_the_customer_stays_open(): void
    {
        $this->get($this->customer->generateAuthUrl())
            ->assertCookie(Auth::guard('contact')->getRecallerName());
        $this->member->deactivate();
        $this->app['auth']->forgetGuards();

        $this->comment();

        $this->assertDatabaseHas('comments', ['contact_id' => $this->customer->id]);
    }

    public function test_the_end_of_an_impersonation_keeps_the_remember_token_of_the_customer(): void
    {
        $this->customer->forceFill(['remember_token' => 'token-of-the-customer'])->save();
        $this->get($this->impersonationLink($this->member, $this->customer));

        $this->member->deactivate();
        $this->app['auth']->forgetGuards();
        $this->comment();

        $this->assertGuest('contact');
        $this->assertSame('token-of-the-customer', $this->customer->fresh()->remember_token);
    }

    public function test_a_link_from_before_the_update_does_not_sign_in_as_a_team_contact(): void
    {
        $path = URL::temporarySignedRoute('authenticate-contact', now()->addDay(), [
            'contactUuid' => $this->ownerContact->uuid,
        ], absolute: false);

        $this->get($this->publicUrl($path))->assertRedirect('/posts')->assertSessionHas('info');
        $this->assertGuest('contact');
    }

    public function test_the_own_public_site_link_of_a_user_works(): void
    {
        $this->get($this->ownerContact->generateAuthUrl())->assertRedirect('/posts');
        $this->assertAuthenticatedAs($this->ownerContact, 'contact');

        $this->newBrowser();
        $this->get($this->ownerContact->generateEmailAuthUrl('/posts/1'))->assertRedirect('/posts/1');
        $this->assertAuthenticatedAs($this->ownerContact, 'contact');
    }

    // ------------------------------------------------------------ the sessions of team contacts

    public function test_a_session_as_a_team_contact_without_a_mark_ends(): void
    {
        // Before the update, a member could open this session as the owner.
        $this->withSession([Auth::guard('contact')->getName() => $this->ownerContact->id]);

        $this->comment();

        $this->assertGuest('contact');
        $this->assertDatabaseCount('comments', 0);
    }

    public function test_the_mark_of_another_user_does_not_open_a_team_contact(): void
    {
        $this->withSession([
            Auth::guard('contact')->getName() => $this->ownerContact->id,
            EndContactImpersonation::SESSION_KEY => $this->member->id,
        ]);

        $this->comment();

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_the_own_link_opens_a_session_that_stays_open(): void
    {
        $this->get($this->ownerContact->generateAuthUrl());
        $this->app['auth']->forgetGuards();

        $this->comment();

        $this->assertDatabaseHas('comments', ['contact_id' => $this->ownerContact->id]);
    }

    public function test_a_user_of_the_dashboard_writes_on_the_public_site_as_the_own_contact(): void
    {
        $this->actingAs($this->member)->withSession(['client_id' => $this->client->id]);
        $this->get($this->publicUrl('/posts'))->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->member);

        $this->comment();

        $this->assertDatabaseHas('comments', ['contact_id' => $this->member->adminContactFor($this->client)->id]);
    }

    // ------------------------------------------------------------ the identity fields

    public function test_a_member_cannot_change_the_name_or_the_email_of_the_owner_contact(): void
    {
        $url = "/contacts/{$this->ownerContact->id}";

        $this->actingAs($this->member)
            ->patch($url, ['name' => 'Olivia Owner', 'email' => 'member+owner@example.com'])
            ->assertSessionHasErrors('email');
        $this->patch($url, ['name' => 'Someone', 'email' => 'owner@example.com'])
            ->assertSessionHasErrors('name');

        $this->apiAs($this->member);
        foreach (['name' => 'Someone', 'email' => 'member+owner@example.com', 'avatar' => 'https://example.com/a.png'] as $field => $value) {
            $this->patchJson("/api/public/v1{$url}", [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $contact = $this->ownerContact->fresh();
        $this->assertSame(['Olivia Owner', 'owner@example.com'], [$contact->name, $contact->email]);
    }

    public function test_a_member_can_change_the_other_fields_of_the_owner_contact(): void
    {
        $url = "/contacts/{$this->ownerContact->id}";

        $this->actingAs($this->member)
            ->patch($url, ['name' => 'Olivia Owner', 'email' => 'owner@example.com', 'ltv' => 12])
            ->assertSessionHasNoErrors();
        $this->apiAs($this->member)->patchJson("/api/public/v1{$url}", ['mrr' => 7])->assertOk();

        $contact = $this->ownerContact->fresh();
        $this->assertEquals([12, 7], [$contact->ltv, $contact->mrr]);
    }

    public function test_the_contact_upsert_keeps_the_identity_of_the_owner(): void
    {
        $this->apiAs($this->member)
            ->postJson('/api/public/v1/contacts', ['name' => 'Someone', 'email' => 'owner@example.com', 'avatar' => 'https://example.com/a.png', 'mrr' => 5])
            ->assertOk()
            ->assertJsonPath('name', 'Olivia Owner')
            ->assertJsonPath('mrr', 5);

        $this->assertNull($this->ownerContact->fresh()->getRawOriginal('avatar'));
    }

    public function test_a_user_can_change_the_own_contact(): void
    {
        $contact = $this->member->adminContactFor($this->client);

        $this->actingAs($this->member)
            ->patch("/contacts/{$contact->id}", ['name' => 'Max M.', 'email' => 'max@example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Max M.', $contact->fresh()->name);
    }

    // ------------------------------------------------------------ content in the name of a contact

    public function test_a_member_cannot_write_content_in_the_name_of_the_owner(): void
    {
        $asOwner = ['contact_id' => $this->ownerContact->id, 'title' => 'T', 'description' => 'D', 'username' => 'U'];
        $testimonial = Testimonial::factory()->create(['client_id' => $this->client->id, 'contact_id' => $this->customer->id]);

        $this->actingAs($this->member);
        $this->post('/posts', $asOwner)->assertSessionHasErrors('contact_id');
        $this->patch("/posts/{$this->post->id}", $asOwner)->assertSessionHasErrors('contact_id');
        $this->post("/posts/{$this->post->id}/votes", $asOwner)->assertSessionHasErrors('contact_id');
        $this->post('/testimonials', $asOwner)->assertSessionHasErrors('contact_id');
        $this->patch("/testimonials/{$testimonial->id}", $asOwner)->assertSessionHasErrors('contact_id');
        $this->apiAs($this->member)->postJson('/api/public/v1/testimonials', $asOwner)->assertJsonValidationErrors('contact_id');

        $this->assertDatabaseMissing('posts', ['contact_id' => $this->ownerContact->id]);
        $this->assertDatabaseMissing('votes', ['contact_id' => $this->ownerContact->id]);
        $this->assertDatabaseMissing('testimonials', ['contact_id' => $this->ownerContact->id]);
    }

    /** @return array<string, array{mixed}> */
    public static function idsThatAreNotIntegers(): array
    {
        return ['a decimal' => ['.5'], 'a decimal with an exponent' => ['.5e0'], 'a space and text' => [' x']];
    }

    /** MySQL rounds 1.5 to 2, so the rule must not check contact 1. */
    #[DataProvider('idsThatAreNotIntegers')]
    public function test_a_contact_id_must_be_an_integer(string $suffix): void
    {
        $input = ['contact_id' => $this->customer->id.$suffix, 'title' => 'T', 'description' => 'D', 'username' => 'U'];

        $this->actingAs($this->member);
        $this->post('/posts', $input)->assertSessionHasErrors('contact_id');
        $this->post("/posts/{$this->post->id}/votes", $input)->assertSessionHasErrors('contact_id');
        $this->post('/testimonials', $input)->assertSessionHasErrors('contact_id');
        $this->apiAs($this->member);
        $this->postJson('/api/public/v1/testimonials', $input)->assertJsonValidationErrors('contact_id');
        $this->postJson('/api/public/v1/testimonials', [...$input, 'contact_id' => $this->customer->id + 0.5])->assertJsonValidationErrors('contact_id');

        $this->assertDatabaseCount('testimonials', 0);
    }

    public function test_a_member_can_write_content_for_a_customer_and_for_themself(): void
    {
        foreach ([$this->customer, $this->member->adminContactFor($this->client)] as $contact) {
            $input = ['contact_id' => $contact->id, 'title' => 'T', 'description' => 'D', 'username' => 'U'];

            $this->newBrowser();
            $this->actingAs($this->member);
            $this->post('/posts', $input)->assertSessionHasNoErrors();
            $this->post("/posts/{$this->post->id}/votes", $input)->assertSessionHasNoErrors();
            $this->post('/testimonials', $input)->assertSessionHasNoErrors();
            $this->apiAs($this->member)->postJson('/api/public/v1/testimonials', $input)->assertCreated();
        }
    }

    public function test_a_member_can_edit_a_record_that_already_belongs_to_the_owner(): void
    {
        $post = Post::factory()->create(['client_id' => $this->client->id, 'contact_id' => $this->ownerContact->id]);
        $testimonial = Testimonial::factory()->create(['client_id' => $this->client->id, 'contact_id' => $this->ownerContact->id]);
        $input = ['contact_id' => $this->ownerContact->id, 'title' => 'Fixed typo', 'description' => 'D', 'username' => 'U'];

        $this->actingAs($this->member);
        $this->patch("/posts/{$post->id}", $input)->assertSessionHasNoErrors();
        $this->patch("/testimonials/{$testimonial->id}", $input)->assertSessionHasNoErrors();

        $this->assertSame($this->ownerContact->id, $post->fresh()->contact_id);
        $this->get("/posts/{$post->id}/edit")->assertOk()->assertSee('owner@example.com');
    }

    public function test_the_forms_do_not_offer_the_contact_of_another_user(): void
    {
        $this->actingAs($this->member);

        $this->get("/posts/{$this->post->id}/edit")->assertOk()
            ->assertDontSee('owner@example.com')->assertSee('customer@example.com');
        $this->get("/posts/{$this->post->id}/votes")->assertOk()
            ->assertDontSee('Olivia Owner')->assertSee('Carla Customer');
    }

    // ------------------------------------------------------------ the widget

    public function test_the_widget_does_not_sign_a_testimonial_as_a_team_contact(): void
    {
        $this->assertNull(WidgetContactToken::resolve(WidgetContactToken::issue($this->ownerContact), $this->client));
        $this->assertTrue($this->customer->is(WidgetContactToken::resolve(WidgetContactToken::issue($this->customer), $this->client)));
    }

    public function test_the_widget_keeps_the_identity_of_a_team_contact(): void
    {
        $this->withToken($this->client->publishable_key)
            ->postJson('/api/v1/init', [
                'contact' => ['email' => 'owner@example.com', 'name' => 'Someone'],
                'user_hash' => $this->client->identityHashFor('owner@example.com'),
            ])
            ->assertOk()
            ->assertJsonPath('auth_url', $this->publicUrl('/posts'));

        $this->assertSame('Olivia Owner', $this->ownerContact->fresh()->name);
    }

    // ------------------------------------------------------------ the migration

    public function test_the_migration_ends_the_remember_me_logins_of_team_contacts_only(): void
    {
        Contact::query()->update(['remember_token' => 'old-token']);

        (require database_path('migrations/2026_12_31_000100_reset_remember_tokens_of_team_contacts.php'))->up();

        $this->assertNull($this->ownerContact->fresh()->remember_token);
        $this->assertSame('old-token', $this->customer->fresh()->remember_token);
    }
}
