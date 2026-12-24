<?php

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

uses(DatabaseMigrations::class);

it('returns defaults without creating a preference row', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/me/preferences')
        ->assertOk()
        ->assertExactJson([
            'timezone' => 'UTC',
            'date_format' => 'MM/DD/YYYY',
            'email_notifications' => true,
            'post_reminders' => true,
            'weekly_reports' => false,
        ]);
    $this->assertDatabaseCount('user_preferences', 0);
});

it('partially updates only the authenticated users preferences', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($other)->patchJson('/api/v1/me/preferences', ['timezone' => 'Africa/Cairo'])->assertOk();
    $this->actingAs($user)->patchJson('/api/v1/me/preferences', [
        'email_notifications' => false,
        'post_reminders' => false,
    ])->assertOk()->assertExactJson([
        'timezone' => 'UTC',
        'date_format' => 'MM/DD/YYYY',
        'email_notifications' => false,
        'post_reminders' => false,
        'weekly_reports' => false,
    ]);

    $this->assertDatabaseHas('user_preferences', [
        'user_id' => $user->id,
        'timezone' => 'UTC',
        'email_notifications' => false,
        'post_reminders' => false,
    ]);
    $this->assertDatabaseHas('user_preferences', ['user_id' => $other->id, 'timezone' => 'Africa/Cairo']);
});

it('returns 422 for invalid preference types and date formats', function (array $payload, string $field) {
    $user = User::factory()->create();

    $this->actingAs($user)->patchJson('/api/v1/me/preferences', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['errors' => [$field]]]]);
    $this->assertDatabaseCount('user_preferences', 0);
})->with([
    'date format' => [['date_format' => 'DD-YYYY'], 'date_format'],
    'boolean' => [['weekly_reports' => 'yes'], 'weekly_reports'],
    'timezone' => [['timezone' => 'Not/A_Timezone'], 'timezone'],
]);

it('returns 401 for unauthenticated preference reads and writes', function () {
    $this->getJson('/api/v1/me/preferences')->assertUnauthorized();
    $this->patchJson('/api/v1/me/preferences', [])->assertUnauthorized();
});

it('preserves competing fields during concurrent initial preference updates', function () {
    $user = User::factory()->create();
    DB::disconnect();
    $workers = [];
    $sockets = [];
    $updates = [
        ['timezone' => 'Africa/Cairo'],
        ['weekly_reports' => true],
    ];

    try {
        foreach ($updates as $values) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            $pid = pcntl_fork();
            if ($pid === 0) {
                fclose($pair[0]);
                foreach ($sockets as $socket) {
                    fclose($socket);
                }
                try {
                    fwrite($pair[1], "ready\n");
                    fgets($pair[1]);
                    $response = $this->actingAs(User::findOrFail($user->id))
                        ->patchJson('/api/v1/me/preferences', $values);
                    fwrite($pair[1], $response->status() === 200 ? "ok\n" : "HTTP {$response->status()}\n");
                } catch (Throwable $exception) {
                    fwrite($pair[1], $exception->getMessage()."\n");
                }
                DB::disconnect();
                fclose($pair[1]);
                exit(0);
            }
            expect($pid)->toBeGreaterThan(0);
            fclose($pair[1]);
            $workers[] = $pid;
            $sockets[] = $pair[0];
        }

        foreach ($sockets as $socket) {
            stream_set_timeout($socket, 10);
            expect(trim((string) fgets($socket)))->toBe('ready');
        }
        foreach ($sockets as $socket) {
            fwrite($socket, "go\n");
        }
        foreach ($sockets as $socket) {
            expect(trim((string) fgets($socket)))->toBe('ok');
        }
    } finally {
        foreach ($sockets as $socket) {
            fclose($socket);
        }
        foreach ($workers as $pid) {
            pcntl_waitpid($pid, $status);
        }
    }

    $this->assertDatabaseHas('user_preferences', [
        'user_id' => $user->id,
        'timezone' => 'Africa/Cairo',
        'weekly_reports' => true,
    ]);
});
