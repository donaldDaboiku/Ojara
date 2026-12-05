<?php

namespace Tests\Feature;

use App\Domain\Ledger\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConcurrentIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected array $connectionsToTransact = [];

    public function test_two_concurrent_requests_with_one_key_create_one_entry(): void
    {
        $phone = '+23480'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ada',
            'phone' => $phone,
            'password' => 'password123',
            'device_name' => 'test',
        ])->assertCreated();

        $token = $register->json('data.token');
        $businessId = $this->withToken($token)->postJson('/api/v1/businesses', [
            'name' => 'Ada Shop',
            'type' => 'retail',
        ])->assertCreated()->json('data.id');

        $call = $this->withToken($token)->withHeader('X-Business-Id', (string) $businessId);
        $branchId = $call->getJson('/api/v1/branches')->json('data.0.id');
        $accounts = collect($call->getJson('/api/v1/accounts')->json('data'))->keyBy('code');
        $body = json_encode([
            'branch_id' => $branchId,
            'entry_date' => '2026-11-30',
            'memo' => 'Capital',
            'lines' => [
                ['account_id' => $accounts['1000']['id'], 'debit' => '10.0000', 'credit' => '0.0000'],
                ['account_id' => $accounts['3000']['id'], 'debit' => '0.0000', 'credit' => '10.0000'],
            ],
        ], JSON_THROW_ON_ERROR);

        $file = tempnam(sys_get_temp_dir(), 'ojara');
        file_put_contents($file, json_encode([
            'token' => $token,
            'business_id' => $businessId,
            'key' => (string) Str::uuid(),
            'body' => $body,
        ], JSON_THROW_ON_ERROR));

        $script = base_path('tests/Support/post_once.php');
        $processes = [];

        foreach ([0, 1] as $index) {
            $pipes = [];
            $process = proc_open([PHP_BINARY, $script, $file], [
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes, base_path());
            $this->assertIsResource($process);
            $processes[$index] = ['process' => $process, 'pipes' => $pipes];
        }

        $statuses = [];
        $bodies = [];
        foreach ($processes as $index => $running) {
            $output = stream_get_contents($running['pipes'][1]);
            $error = stream_get_contents($running['pipes'][2]);
            fclose($running['pipes'][1]);
            fclose($running['pipes'][2]);
            $exit = proc_close($running['process']);
            $this->assertSame(0, $exit, $error."\n".$output);
            $statuses[$index] = (int) strtok($output, "\n");
            $bodies[$index] = $output;
        }

        @unlink($file);

        $this->assertSame([201, 201], $statuses, implode("\n---\n", array_map(
            fn (string $body): string => substr($body, 0, 400),
            $bodies,
        )));
        $this->assertSame(1, JournalEntry::withoutGlobalScopes()->count());
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        parent::tearDown();
    }
}
