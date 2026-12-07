<?php

namespace Tests\Unit\Passport;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\User;
use Laravel\Passport\ClientRepository;

class RoutesTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMockingConsoleOutput();

        $this->user = factory(User::class)->create();

        // Passport 13 stores hashed secrets; the plain one is only on the new client
        $this->client = app(ClientRepository::class)->createPasswordGrantClient(
            name: 'Test Password Grant Client',
            provider: 'users',
            confidential: true,
        );
    }

    public function testGetAccessTokenWhenUserIdMatchesClientId(): void
    {
        // see laravel/passport#1912: integer user and client IDs must not collide
        $user = User::find($this->client->id)
            ?? factory(User::class)->create(['id' => $this->client->id]);
        $this->assertEquals($this->client->id, $user->id);

        $this->post('/oauth/token', [
            'grant_type' => 'password',
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
            'username' => $user->email,
            'password' => 'secret',
            'scope' => '',
        ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);
    }

    public function testGetAccessTokenWithGoodCredentials(): void
    {
        $this->post('/oauth/token', [
            'grant_type' => 'password',
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
            'username' => $this->user->email,
            'password' => 'secret',
            'scope' => '',
        ])->assertJsonStructure(['access_token', 'refresh_token']);
    }

    public function testDontGetAccessTokenWithBadClientId(): void
    {
        $response = $this->post('/oauth/token', [
            'grant_type' => 'password',
            'client_id' => $this->client->id + 1,
            'client_secret' => $this->client->plainSecret,
            'username' => $this->user->email,
            'password' => 'secret',
            'scope' => '',
        ])->getContent();

        $this->assertEquals([
            'error' => 'invalid_client',
            'error_description' => 'Client authentication failed',
        ], json_decode($response, true));
    }

    public function testDontGetAccessTokenWithBadClientSecret(): void
    {
        $response = $this->post('/oauth/token', [
            'grant_type' => 'password',
            'client_id' => $this->client->id,
            'client_secret' => 'Notthesecretwearelookingfor',
            'username' => $this->user->email,
            'password' => 'secret',
            'scope' => '',
        ])->getContent();

        $this->assertEquals([
            'error' => 'invalid_client',
            'error_description' => 'Client authentication failed',
        ], json_decode($response, true));
    }

    public function testDontGetAccessTokenWithBadUsername(): void
    {
        $response = $this->post('/oauth/token', [
            'grant_type' => 'password',
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
            'username' => 'nottheusersname',
            'password' => 'secret',
            'scope' => '',
        ])->getContent();

        $this->assertEquals(
            [
                'error' => 'invalid_grant',
                'error_description' => 'The user credentials were incorrect.',
            ],
            json_decode($response, true)
        );
    }

    public function testDontGetAccessTokenWithBadUserPassword(): void
    {
        $response = $this->post('/oauth/token', [
            'grant_type' => 'password',
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
            'username' => $this->user->email,
            'password' => 'notthesecret',
            'scope' => '',
        ])->getContent();

        $this->assertEquals(
            [
                'error' => 'invalid_grant',
                'error_description' => 'The user credentials were incorrect.',
            ],
            json_decode($response, true)
        );
    }
}
