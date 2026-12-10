<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabase;
use App\Http\Controllers\HealthController;
use App\Models\User;
use App\Services\AI\AiQuota;
use App\Services\AI\GeminiParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OpsFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_quota_blocks_calls_after_the_daily_limit(): void
    {
        config(['services.devflow_ai.daily_limit_per_user' => 2]);
        $quota = app(AiQuota::class);

        $this->assertTrue($quota->consume(7));
        $this->assertTrue($quota->consume(7));
        $this->assertFalse($quota->consume(7));
        $this->assertSame(0, $quota->remaining(7));
        // Pengguna lain punya jatah sendiri.
        $this->assertTrue($quota->consume(8));
    }

    public function test_gemini_parser_stops_calling_the_api_when_quota_is_used_up(): void
    {
        config([
            'services.devflow_ai.enabled' => true,
            'services.devflow_ai.key' => 'test-key',
            'services.devflow_ai.daily_limit_per_user' => 1,
        ]);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['type' => 'expense', 'amount' => 15000])]]]])]);
        $user = User::factory()->create();
        $parser = app(GeminiParser::class);

        $this->assertSame('expense', $parser->parse($user, 'kopi 15rb')['type']);
        $this->assertNull($parser->parse($user, 'kopi 15rb'));
        Http::assertSentCount(1);
    }

    public function test_health_endpoint_reports_database_and_scheduler(): void
    {
        $this->getJson('/health')->assertOk()
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.scheduler', 'unknown');

        Cache::forever(HealthController::SCHEDULER_HEARTBEAT_KEY, now()->subMinutes(30)->toIso8601String());
        $this->getJson('/health')->assertStatus(503)->assertJsonPath('status', 'fail');

        Cache::forever(HealthController::SCHEDULER_HEARTBEAT_KEY, now()->toIso8601String());
        Cache::forever(BackupDatabase::LAST_SUCCESS_KEY, now()->subDays(3)->toIso8601String());
        $this->getJson('/health')->assertOk()->assertJsonPath('status', 'degraded');
    }

    public function test_backup_command_writes_a_gzip_and_prunes_old_files(): void
    {
        Storage::fake('local');
        $file = tempnam(sys_get_temp_dir(), 'ledger-db');
        file_put_contents($file, 'SQLite format 3 fake');
        config(['database.connections.backup_test' => ['driver' => 'sqlite', 'database' => $file]]);
        Storage::disk('local')->put('backups/ledger-old.sql.gz', 'old');
        touch(Storage::disk('local')->path('backups/ledger-old.sql.gz'), now()->subDays(30)->getTimestamp());

        $this->artisan('db:backup', ['--connection' => 'backup_test'])->assertSuccessful();

        $files = Storage::disk('local')->files('backups');
        $this->assertCount(1, $files);
        $this->assertSame('SQLite format 3 fake', gzdecode(Storage::disk('local')->get($files[0])));
        $this->assertNotNull(Cache::get(BackupDatabase::LAST_SUCCESS_KEY));
        @unlink($file);
    }
}
