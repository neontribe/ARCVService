<?php

namespace Tests\Unit\Passport;

use App\Trader;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

/**
 * The Passport 13 deploy steps: did it work? Covers the oauth_clients migration, passport:hash, and client restrictions.
 */
class ClientUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_07_120000_update_oauth_clients_for_passport_13.php';
    private const PLAIN_SECRET = 'plain-text-secret-from-dot-env';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = factory(User::class)->create();
        $this->user->traders()->sync([factory(Trader::class)->create()->id]);
    }

    private function passwordGrant(int $clientId, string $secret): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/oauth/token', [
            'grant_type' => 'password',
            'client_id' => $clientId,
            'client_secret' => $secret,
            'username' => $this->user->email,
            'password' => 'secret',
            'scope' => '',
        ]);
    }

    private function apiLogin(int $clientId, string $secret): \Illuminate\Testing\TestResponse
    {
        config([
            'passport.password_client' => $clientId,
            'passport.password_client_secret' => $secret,
        ]);

        return $this->postJson(route('api.login'), [
            'username' => $this->user->email,
            'password' => 'secret',
        ]);
    }

    public function testPassportHashLetsPlainTextSecretClientLogIn(): void
    {
        // a client as the servers have it today: secret stored in plain text
        $id = DB::table('oauth_clients')->insertGetId([
            'name' => 'Rose Vouchers Password Grant Client',
            'secret' => self::PLAIN_SECRET,
            'provider' => 'users',
            'redirect_uris' => '[]',
            'grant_types' => '["password","refresh_token"]',
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Artisan::call('passport:hash', ['--force' => true]);

        $stored = DB::table('oauth_clients')->where('id', $id)->value('secret');
        $this->assertNotEquals(self::PLAIN_SECRET, $stored);
        $this->assertTrue(Hash::check(self::PLAIN_SECRET, $stored));

        // .env keeps the plain secret
        $this->apiLogin($id, self::PLAIN_SECRET)
            ->assertOk()
            ->assertJsonStructure(['access_token', 'expires_in', 'refresh_token']);
    }

    public function testMigrationUpgradesPassport12ClientAndRollsBack(): void
    {
        $migration = require database_path(self::MIGRATION);

        // back to the Passport 12 layout, with a client as the servers have it today
        $migration->down();
        $this->assertTrue(Schema::hasColumns('oauth_clients', ['user_id', 'redirect', 'password_client']));

        $id = DB::table('oauth_clients')->insertGetId([
            'user_id' => null,
            'name' => 'Rose Vouchers Password Grant Client',
            'secret' => self::PLAIN_SECRET,
            'provider' => 'users',
            'redirect' => 'http://localhost',
            'personal_access_client' => false,
            'password_client' => true,
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // deploy: migrate, then passport:hash
        $migration->up();
        Artisan::call('passport:hash', ['--force' => true]);

        $this->assertFalse(Schema::hasColumns('oauth_clients', ['user_id', 'redirect', 'password_client']));
        $client = DB::table('oauth_clients')->find($id);
        // Passport's legacy accessor also adds client_credentials, implicit and device_code
        $grantTypes = json_decode($client->grant_types, true);
        $this->assertContains('password', $grantTypes);
        $this->assertContains('refresh_token', $grantTypes);
        $this->assertNotContains('personal_access', $grantTypes);
        $this->assertEquals(['http://localhost'], json_decode($client->redirect_uris, true));
        $this->assertNull($client->owner_id);

        $this->passwordGrant($id, self::PLAIN_SECRET)
            ->assertOk()
            ->assertJsonStructure(['access_token', 'refresh_token']);

        // rollback restores the old columns and values
        $migration->down();
        $client = DB::table('oauth_clients')->find($id);
        $this->assertFalse(Schema::hasColumns('oauth_clients', ['owner_id', 'redirect_uris', 'grant_types']));
        $this->assertEquals(1, $client->password_client);
        $this->assertEquals(0, $client->personal_access_client);
        $this->assertEquals('http://localhost', $client->redirect);
        $this->assertNull($client->user_id);

        // leave the schema as the rest of the suite expects it
        $migration->up();
    }

    public function testClientWithoutPasswordGrantIsRejected(): void
    {
        $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Test Client Credentials Client');

        $this->passwordGrant($client->id, $client->plainSecret)
            ->assertStatus(400)
            ->assertJsonPath('error', 'unauthorized_client');
    }

    public function testRevokedClientIsRejected(): void
    {
        $client = app(ClientRepository::class)->createPasswordGrantClient(
            name: 'Test Password Grant Client',
            provider: 'users',
            confidential: true,
        );
        $client->forceFill(['revoked' => true])->save();

        $this->passwordGrant($client->id, $client->plainSecret)
            ->assertUnauthorized()
            ->assertJsonPath('error', 'invalid_client');
    }
}
