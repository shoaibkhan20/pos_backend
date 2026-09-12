<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_list_formatted_and_filtered_activity_logs(): void
    {
        $user = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'mobile' => '1234567890',
            'cnic' => '12345-6789012-3',
            'password' => bcrypt('secret'),
        ]);

        ActivityLog::query()->delete();
        ActivityLog::create([
            'user_id' => $user->id,
            'action_type' => 'update',
            'model_type' => 'App\\Models\\Product',
            'model_id' => 42,
            'title' => 'Updated Product',
            'description' => 'Updated Product (Blue Shirt)',
            'meta' => [
                'attributes' => ['name' => 'Blue Shirt', 'password' => 'must-not-leak'],
                'changed' => ['price' => '1250.00', 'updated_at' => now()->toJSON()],
            ],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test Browser',
        ]);
        ActivityLog::create([
            'action_type' => 'create',
            'model_type' => 'App\\Models\\Customer',
            'model_id' => 9,
            'title' => 'Created Customer',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/activity-logs?action=update&model=product&per_page=10');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.action.label', 'Update')
            ->assertJsonPath('data.0.action.color', 'warning')
            ->assertJsonPath('data.0.actor.name', 'Admin User')
            ->assertJsonPath('data.0.subject.type', 'Product')
            ->assertJsonPath('data.0.subject.label', 'Blue Shirt')
            ->assertJsonMissingPath('data.0.description')
            ->assertJsonMissingPath('data.0.meta')
            ->assertJsonMissingPath('data.0.changes')
            ->assertJsonMissing(['password' => 'must-not-leak']);
    }

    public function test_authenticated_user_can_get_full_activity_log_details(): void
    {
        $user = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'mobile' => '1234567890',
            'cnic' => '12345-6789012-3',
            'password' => bcrypt('secret'),
        ]);

        ActivityLog::query()->delete();
        $log = ActivityLog::create([
            'user_id' => $user->id,
            'action_type' => 'update',
            'model_type' => 'App\\Models\\Product',
            'model_id' => 42,
            'title' => 'Updated Product',
            'description' => 'Updated Product (Blue Shirt)',
            'meta' => [
                'attributes' => ['name' => 'Blue Shirt', 'password' => 'must-not-leak'],
                'changed' => ['price' => '1250.00'],
            ],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test Browser',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson("/api/activity-logs/{$log->id}");

        $response->assertOk()
            ->assertJsonPath('data.description', 'Updated Product (Blue Shirt)')
            ->assertJsonPath('data.actor.email', 'admin@example.com')
            ->assertJsonPath('data.subject.model_class', 'App\\Models\\Product')
            ->assertJsonPath('data.changes.0.label', 'Price')
            ->assertJsonPath('data.request.ip_address', '127.0.0.1')
            ->assertJsonMissing(['password' => 'must-not-leak']);
    }

    public function test_activity_logs_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/activity-logs')->assertUnauthorized();
    }
}
