<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Participation\Entities\Batch;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use App\Participation\Entities\PaymentMethod;
use App\Participation\Tests\Concerns\StoresPaymentSlips;
use App\Participation\UseCases\RecordPaymentUseCase;
use App\Participation\UseCases\Requests\RecordPaymentRequest;
use DateTimeImmutable;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Imagick;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Throwable;

final class RecordPaymentTest extends TestCase
{
    use StoresPaymentSlips;

    #[Test]
    public function it_stores_the_payment_amount_method_date_and_actor(): void
    {
        $participant = Participant::factory()->create();
        $admin = User::factory()->superAdmin()->create(['name' => 'Buddhika']);

        $response = $this->actingAs($admin)->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500.50',
                'method' => 'bank_transfer',
                'paid_at' => '2026-11-20',
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Payment recorded.');

        $payment = Payment::query()->sole();

        $this->assertSame($participant->getKey(), $payment->participant_id);
        $this->assertSame('1500.50', $payment->amount);
        $this->assertSame(PaymentMethod::BankTransfer, $payment->method);
        $this->assertSame('2026-11-20', $payment->paid_at->toDateString());
        $this->assertSame($admin->getKey(), $payment->recorded_by);
        $this->assertSame('Buddhika', $payment->recorded_by_name);
        $this->assertNull($payment->slip_path);
    }

    #[Test]
    public function it_stores_an_uploaded_slip_on_the_default_disk(): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();
        $key = $this->storeUploadedSlip('slip.pdf');

        $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => $key,
            ],
        )->assertRedirect();

        $payment = Payment::query()->sole();

        $this->assertStringStartsWith('payment-slips/', $payment->slip_path);
        Storage::disk()->assertExists($payment->slip_path);
        Storage::disk()->assertMissing($key);
    }

    #[Test]
    public function it_removes_the_stored_slip_when_the_payment_cannot_be_saved(): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();
        $admin = User::factory()->superAdmin()->create();
        $key = $this->storeUploadedSlip('slip.pdf');

        Payment::creating(static function (): void {
            throw new RuntimeException('Payment could not be saved.');
        });

        $this->expectException(RuntimeException::class);

        try {
            app(RecordPaymentUseCase::class)->handle(new RecordPaymentRequest(
                participant: $participant,
                recordedBy: $admin,
                amount: 1500.0,
                method: 'cash',
                paidAt: new DateTimeImmutable('2026-11-20'),
                slipKey: $key,
            ));
        } finally {
            $this->assertSame([], Storage::disk()->allFiles('payment-slips'));
        }
    }

    #[DataProvider('supportedSlipFormats')]
    #[Test]
    public function it_accepts_supported_slip_formats(string $name): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();
        $key = $this->storeUploadedSlip($name);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => $key,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $payment = Payment::query()->sole();

        Storage::disk()->assertExists($payment->slip_path);
    }

    #[DataProvider('heicSlipNames')]
    #[Test]
    public function it_converts_heic_and_heif_slips_to_jpeg(string $name): void
    {
        Storage::fake('local');

        if (! $this->canConvertHeic(__DIR__.'/Fixtures/sample.heic')) {
            $this->markTestSkipped('HEIC conversion requires Imagick with HEIC support or the ImageMagick CLI.');
        }

        $participant = Participant::factory()->create();
        $key = $this->storeUploadedSlip($name);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => $key,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $payment = Payment::query()->sole();

        $this->assertStringStartsWith('payment-slips/', $payment->slip_path);
        $this->assertStringEndsWith('.jpg', $payment->slip_path);
        $this->assertSame('image/jpeg', Storage::disk()->mimeType($payment->slip_path));
        $this->assertSame(1, count(Storage::disk()->allFiles('payment-slips')));
        Storage::disk()->assertMissing($key);
    }

    #[Test]
    public function it_rejects_an_unsupported_slip_format(): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();
        $key = 'payment-slips/incoming/'.Str::uuid().'.gif';
        Storage::disk()->put($key, 'GIF89a');

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => $key,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('slip_key');
        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function it_rejects_a_slip_key_that_was_never_uploaded(): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => 'payment-slips/incoming/'.Str::uuid().'.pdf',
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('slip_key');
        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function it_rejects_a_slip_key_uploaded_for_another_purpose(): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();
        $key = $this->storeUploadedSpreadsheet("Timestamp,Name\n", 'participants.csv');

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => $key,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('slip_key');
        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function it_rejects_a_slip_key_outside_the_upload_directory(): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();
        Storage::disk()->put('payment-slips/'.($path = Str::uuid().'.pdf'), $this->uploadContents('pdf'));

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => 'payment-slips/'.$path,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('slip_key');
        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function it_rejects_a_slip_whose_contents_do_not_match_its_extension(): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();
        $key = 'payment-slips/incoming/'.Str::uuid().'.pdf';
        Storage::disk()->put($key, '<html><script>alert(1)</script></html>');

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => $key,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('slip_key');
        $this->assertSame(0, Payment::query()->count());
        Storage::disk()->assertMissing($key);
    }

    #[Test]
    public function it_rejects_valid_contents_saved_under_the_wrong_extension(): void
    {
        Storage::fake('local');

        $participant = Participant::factory()->create();
        $key = 'payment-slips/incoming/'.Str::uuid().'.pdf';
        Storage::disk()->put($key, $this->uploadContents('jpg'));

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
                'slip_key' => $key,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('slip_key');
        $this->assertSame(0, Payment::query()->count());
        Storage::disk()->assertMissing($key);
    }

    #[Test]
    public function it_shows_the_payment_in_history_with_a_date_and_the_added_by_name(): void
    {
        $participant = Participant::factory()->create();
        $admin = User::factory()->superAdmin()->create(['name' => 'Buddhika']);

        $this->actingAs($admin)->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
            ],
        )->assertRedirect();

        $response = $this->actingAs($admin)->get(
            route('participants.show', [$participant, 'tab' => 'payment']),
        );

        $response->assertOk();
        $response->assertSee('20 Nov 2026', false);
        $response->assertDontSee('20 Nov 2026,', false);
        $response->assertSee('Buddhika');
        $response->assertSee('Added by');
        $response->assertViewHas('summary', fn (array $summary): bool => $summary['totalPaid'] === 1500.0);
    }

    #[Test]
    public function it_renders_a_date_only_form_without_a_note_field(): void
    {
        $participant = Participant::factory()->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('participants.show', [$participant, 'tab' => 'payment']));

        $response->assertOk();
        $response->assertSee('Paid on');
        $response->assertSee('type="date"', false);
        $response->assertDontSee('name="note"', false);
        $response->assertDontSee('>Note<', false);
        $this->assertFalse(Schema::hasColumn('payments', 'note'));
    }

    #[Test]
    public function it_rejects_an_empty_payment_payload(): void
    {
        $participant = Participant::factory()->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [],
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors(['amount', 'method', 'paid_at']);
        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function it_rejects_a_paid_date_that_includes_a_time(): void
    {
        $participant = Participant::factory()->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20 12:30',
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('paid_at');
        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function an_admin_cannot_record_a_payment_for_another_batch(): void
    {
        $admin = User::factory()->admin()->create(['batch_id' => Batch::factory()]);
        $participant = Participant::factory()->for(Batch::factory())->create();

        $this->actingAs($admin)->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
            ],
        )->assertNotFound();

        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function a_participant_cannot_record_a_payment(): void
    {
        $participant = Participant::factory()->create();

        $this->actingAs(User::factory()->create())->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
            ],
        )->assertForbidden();

        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function a_guest_is_redirected_to_login_when_recording_a_payment(): void
    {
        $participant = Participant::factory()->create();

        $this->post(
            route('participants.payments.store', $participant),
            [
                'amount' => '1500',
                'method' => 'cash',
                'paid_at' => '2026-11-20',
            ],
        )->assertRedirect(route('login'));

        $this->assertSame(0, Payment::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function supportedSlipFormats(): array
    {
        return [
            'pdf' => ['slip.pdf'],
            'jpg' => ['slip.jpg'],
            'jpeg' => ['slip.jpeg'],
            'png' => ['slip.png'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function heicSlipNames(): array
    {
        return [
            'heic' => ['slip.heic'],
            'heif' => ['slip.heif'],
        ];
    }

    private function canConvertHeic(string $source): bool
    {
        if (extension_loaded('imagick')) {
            try {
                $image = new Imagick($source);
                $image->setImageFormat('jpeg');
                $image->getImageBlob();
                $image->clear();

                return true;
            } catch (Throwable) {
                // Fall through to the ImageMagick command check.
            }
        }

        $target = tempnam(sys_get_temp_dir(), 'heic-check-').'.jpg';

        try {
            $process = Process::run(['magick', $source, '-quality', '90', $target]);

            return $process->successful() && is_file($target) && filesize($target) > 0;
        } catch (Throwable) {
            return false;
        } finally {
            @unlink($target);
        }
    }
}
