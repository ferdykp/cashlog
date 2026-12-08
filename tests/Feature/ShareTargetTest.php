<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShareTargetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->actingAs(User::factory()->create());
    }

    public function test_server_receives_shared_invoice_and_keeps_it_until_consumer_deletes_it(): void
    {
        $upload = UploadedFile::fake()->image('invoice.png');
        $original = file_get_contents($upload->getRealPath());
        $redirect = $this->post('/share-target', ['files' => $upload])
            ->assertStatus(303);

        $url = $redirect->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('/scan', parse_url($url, PHP_URL_PATH));
        $this->assertSame('server-received', $query['shareStatus']);
        $this->assertCount(1, Storage::disk('private')->files('share-target'));

        $this->get('/share-target/'.$query['shareId'])
            ->assertOk()
            ->assertHeader('X-Ledger-Name', 'invoice.png')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($original, false);

        $this->get('/share-target/'.$query['shareId'])->assertOk();
        $this->delete('/share-target/'.$query['shareId'])->assertNoContent();
        $this->assertSame([], Storage::disk('private')->files('share-target'));
        $this->get('/share-target/'.$query['shareId'])->assertNotFound();
    }

    public function test_missing_file_redirects_to_scan_with_actionable_status(): void
    {
        $this->post('/share-target', ['text' => 'invoice'])
            ->assertStatus(303)
            ->assertRedirect('/scan?source=share&shareStatus=no-file');
    }

    public function test_android_file_field_fallback_is_accepted(): void
    {
        $this->post('/share-target', [
            'android-file' => UploadedFile::fake()->image('invoice.jpg'),
        ])->assertStatus(303);

        $this->assertCount(1, Storage::disk('private')->files('share-target'));
    }

    public function test_stale_shared_files_are_cleaned_without_deleting_recent_files(): void
    {
        $disk = Storage::disk('private');
        $disk->put('share-target/old', 'old');
        $disk->put('share-target/recent', 'recent');
        touch($disk->path('share-target/old'), now()->subDays(2)->timestamp);

        $this->artisan('share-target:cleanup')->assertSuccessful();

        $disk->assertMissing('share-target/old');
        $disk->assertExists('share-target/recent');
    }

    public function test_shared_file_cannot_be_read_by_another_session(): void
    {
        $redirect = $this->post('/share-target', [
            'files' => UploadedFile::fake()->image('invoice.png'),
        ])->assertStatus(303);
        parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->flushSession();
        $this->actingAs(User::factory()->create());
        $this->get('/share-target/'.$query['shareId'])->assertNotFound();
        $this->assertCount(1, Storage::disk('private')->files('share-target'));
    }
}
