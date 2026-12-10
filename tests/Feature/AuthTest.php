<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receives_uuid_and_bearer_token_with_encrypted_email(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Alice Silva',
            'email' => '  Alice@Example.COM  ',
            'password' => 'password123',
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'user' => ['id', 'name', 'email', 'created_at'],
                'token',
                'token_type',
            ])
            ->assertJsonPath('user.name', 'Alice Silva')
            ->assertJsonPath('user.email', 'alice@example.com')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.email_hash');

        $userId = (string) $response->json('user.id');

        $this->assertTrue(Str::isUuid($userId));

        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'email_hash' => User::hashEmail('alice@example.com'),
        ]);

        $rawStoredEmail = DB::table('users')->where('id', $userId)->value('email');
        $this->assertNotSame('alice@example.com', $rawStoredEmail);
    }

    public function test_registration_prevents_duplicate_email_case_insensitively(): void
    {
        User::factory()->create([
            'email' => 'alice@example.com',
        ]);

        $response = $this->postJson('/api/register', [
            'name' => 'Outra Pessoa',
            'email' => 'ALICE@example.com',
            'password' => 'password123',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonMissingValidationErrors(['email_hash']);
    }

    public function test_registration_validates_required_fields_and_password_length(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => '',
            'email' => 'email-invalido',
            'password' => '123',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_user_can_login_using_blind_index_regardless_of_email_case(): void
    {
        $user = User::factory()->create([
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => '  ALICE@EXAMPLE.COM ',
            'password' => 'password123',
        ]);

        $response
            ->assertOk()
            ->assertJsonStructure([
                'user' => ['id', 'name', 'email', 'created_at'],
                'token',
                'token_type',
            ])
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'alice@example.com')
            ->assertJsonPath('token_type', 'Bearer');
    }

    public function test_login_returns_identical_unauthorized_error_for_wrong_password_or_unknown_email(): void
    {
        User::factory()->create([
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        $wrongPasswordResponse = $this->postJson('/api/login', [
            'email' => 'alice@example.com',
            'password' => 'senha-errada',
        ]);

        $unknownEmailResponse = $this->postJson('/api/login', [
            'email' => 'naoexiste@example.com',
            'password' => 'password123',
        ]);

        $wrongPasswordResponse
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Invalid credentials.']);

        $unknownEmailResponse
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Invalid credentials.']);
    }

    public function test_authenticated_user_can_logout_and_revoked_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $firstToken = $user->createToken('postman')->plainTextToken;
        $secondToken = $user->createToken('mobile')->plainTextToken;

        $logoutResponse = $this->withToken($firstToken)
            ->postJson('/api/logout');

        $logoutResponse
            ->assertOk()
            ->assertExactJson(['message' => 'Logged out successfully.']);

        $this->assertDatabaseCount('personal_access_tokens', 1);

        Auth::forgetGuards();

        $this->withToken($firstToken)
            ->getJson('/api/user')
            ->assertUnauthorized();

        Auth::forgetGuards();

        $this->withToken($secondToken)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_unauthenticated_api_request_returns_401_json_even_without_accept_header(): void
    {
        $this->get('/api/user')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }
}
