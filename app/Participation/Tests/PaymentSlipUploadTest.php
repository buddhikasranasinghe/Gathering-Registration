<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Foundation\Uploads\UploadPurpose;
use App\Identity\Entities\User;
use App\Participation\Entities\Payment;
use App\Participation\Tests\Concerns\StoresPaymentSlips;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;

final class PaymentSlipUploadTest extends TestCase
{
    use StoresPaymentSlips;

    #[Test]
    public function an_administrator_can_request_an_upload_url(): void
    {
        $this->fakeUploadDisk();

        $response = $this->actingAs(User::factory()->superAdmin()->create())->postJson(
            route('payments.slips.upload-url'),
            ['filename' => 'slip.pdf', 'size' => 1024],
        );

        $response->assertOk();
        $response->assertJsonStructure(['key', 'url', 'headers']);

        $key = $response->json('key');

        $this->assertIsString($key);
        $this->assertStringStartsWith(UploadPurpose::PaymentSlip->incomingDirectory().'/', $key);
        $this->assertStringEndsWith('.pdf', $key);
    }

    #[Test]
    public function a_participant_cannot_request_an_upload_url(): void
    {
        Storage::fake('local');

        $this->actingAs(User::factory()->create())
            ->postJson(route('payments.slips.upload-url'), ['filename' => 'slip.pdf', 'size' => 1024])
            ->assertForbidden();
    }

    #[Test]
    public function a_guest_cannot_request_an_upload_url(): void
    {
        Storage::fake('local');

        $this->postJson(route('payments.slips.upload-url'), ['filename' => 'slip.pdf', 'size' => 1024])
            ->assertUnauthorized();
    }

    #[Test]
    public function it_rejects_an_unsupported_file_extension(): void
    {
        Storage::fake('local');

        $this->actingAs(User::factory()->superAdmin()->create())
            ->postJson(route('payments.slips.upload-url'), ['filename' => 'slip.gif', 'size' => 1024])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('filename');
    }

    #[Test]
    public function it_rejects_a_file_larger_than_five_megabytes(): void
    {
        Storage::fake('local');

        $this->actingAs(User::factory()->superAdmin()->create())
            ->postJson(route('payments.slips.upload-url'), [
                'filename' => 'slip.pdf',
                'size' => Payment::SLIP_MAX_BYTES + 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('size');
    }

    #[Test]
    public function the_prepared_url_stores_the_uploaded_file(): void
    {
        $this->fakeUploadDisk();

        $url = $this->actingAs(User::factory()->superAdmin()->create())
            ->postJson(route('payments.slips.upload-url'), ['filename' => 'slip.pdf', 'size' => 1024])
            ->json('url');

        $response = $this->call('PUT', $url, [], [], [], [], $this->uploadContents('pdf'));

        $response->assertNoContent();
        Storage::disk()->assertExists($this->keyFromUrl($url));
    }

    #[Test]
    public function the_prepared_url_requires_a_valid_signature(): void
    {
        $this->fakeUploadDisk();

        $url = $this->actingAs(User::factory()->superAdmin()->create())
            ->postJson(route('payments.slips.upload-url'), ['filename' => 'slip.pdf', 'size' => 1024])
            ->json('url');

        $tampered = preg_replace('/signature=[^&]+/', 'signature=invalid', (string) $url);

        $this->call('PUT', $tampered, [], [], [], [], $this->uploadContents('pdf'))
            ->assertForbidden();

        Storage::disk()->assertMissing($this->keyFromUrl($url));
    }

    #[Test]
    public function the_prune_command_deletes_only_stale_uploads(): void
    {
        Storage::fake('local');

        $stale = 'payment-slips/incoming/'.Str::uuid().'.pdf';
        $fresh = 'payment-slips/incoming/'.Str::uuid().'.pdf';

        Storage::disk()->put($stale, $this->uploadContents('pdf'));
        Storage::disk()->put($fresh, $this->uploadContents('pdf'));

        touch(Storage::disk()->path($stale), now()->subDays(2)->getTimestamp());

        $this->artisan('uploads:prune-incoming')->assertSuccessful();

        Storage::disk()->assertMissing($stale);
        Storage::disk()->assertExists($fresh);
    }
}
