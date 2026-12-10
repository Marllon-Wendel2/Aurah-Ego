<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_access_task_endpoints(): void
    {
        $task = Task::factory()->create();

        $this->getJson('/api/tasks')->assertUnauthorized();
        $this->postJson('/api/tasks', ['title' => 'Sem token'])->assertUnauthorized();
        $this->getJson("/api/tasks/{$task->id}")->assertUnauthorized();
        $this->patchJson("/api/tasks/{$task->id}", ['title' => 'Alterar'])->assertUnauthorized();
        $this->deleteJson("/api/tasks/{$task->id}")->assertUnauthorized();
    }

    public function test_user_can_create_task_with_default_pending_status_and_cannot_spoof_owner(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        Sanctum::actingAs($alice);

        $response = $this->postJson('/api/tasks', [
            'title' => 'Estudar Laravel Sanctum',
            'description' => 'Revisar Bearer Tokens e Policies',
            'user_id' => $bob->id,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.title', 'Estudar Laravel Sanctum')
            ->assertJsonPath('data.description', 'Revisar Bearer Tokens e Policies')
            ->assertJsonPath('data.status', TaskStatus::Pending->value)
            ->assertJsonPath('data.status_label', 'Pendente')
            ->assertJsonPath('data.user_id', $alice->id);

        $taskId = (string) $response->json('data.id');
        $this->assertTrue(Str::isUuid($taskId));

        $this->assertDatabaseHas('tasks', [
            'id' => $taskId,
            'user_id' => $alice->id,
            'status' => TaskStatus::Pending->value,
        ]);
    }

    public function test_task_creation_validates_required_title_and_status_enum(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/tasks', [
            'title' => '',
            'status' => 'em_andamento',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'status']);
    }

    public function test_user_only_lists_their_own_tasks_and_can_filter_by_status(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        Task::factory()->for($alice)->pending()->count(2)->create();
        Task::factory()->for($alice)->completed()->count(1)->create();
        Task::factory()->for($bob)->pending()->count(3)->create();

        Sanctum::actingAs($alice);

        $this->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3);

        $this->getJson('/api/tasks?status=pending')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/tasks?status=completed')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_user_can_view_update_and_delete_their_own_task(): void
    {
        $alice = User::factory()->create();
        $task = Task::factory()->for($alice)->pending()->create([
            'title' => 'Título original',
            'description' => 'Descrição original',
        ]);

        Sanctum::actingAs($alice);

        $this->getJson("/api/tasks/{$task->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $task->id)
            ->assertJsonPath('data.title', 'Título original');

        $this->patchJson("/api/tasks/{$task->id}", [
            'status' => TaskStatus::Completed->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Título original')
            ->assertJsonPath('data.description', 'Descrição original')
            ->assertJsonPath('data.status', TaskStatus::Completed->value)
            ->assertJsonPath('data.status_label', 'Concluída');

        $this->deleteJson("/api/tasks/{$task->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_user_cannot_view_another_users_task(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $aliceTask = Task::factory()->for($alice)->create();

        Sanctum::actingAs($bob);

        $this->getJson("/api/tasks/{$aliceTask->id}")
            ->assertForbidden();
    }

    public function test_user_cannot_update_another_users_task(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $aliceTask = Task::factory()->for($alice)->pending()->create([
            'title' => 'Tarefa privada da Alice',
        ]);

        Sanctum::actingAs($bob);

        $this->patchJson("/api/tasks/{$aliceTask->id}", [
            'title' => 'Tentativa de invasão',
            'status' => TaskStatus::Completed->value,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $aliceTask->id,
            'title' => 'Tarefa privada da Alice',
            'status' => TaskStatus::Pending->value,
        ]);
    }

    public function test_user_cannot_delete_another_users_task(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $aliceTask = Task::factory()->for($alice)->create();

        Sanctum::actingAs($bob);

        $this->deleteJson("/api/tasks/{$aliceTask->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $aliceTask->id]);
    }

    public function test_invalid_uuid_or_nonexistent_task_returns_404_not_found(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/tasks/99999')->assertNotFound();

        $nonExistentUuid = (string) Str::uuid7();
        $this->getJson("/api/tasks/{$nonExistentUuid}")->assertNotFound();
    }
}
