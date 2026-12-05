<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Foundation\Tests\Concerns\StoresDirectUploads;
use App\Foundation\Tests\TestCase;
use App\Foundation\Uploads\UploadPurpose;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

final class ActivityDocumentTest extends TestCase
{
    use StoresDirectUploads;

    #[Test]
    public function when_an_organiser_uploads_a_document_then_it_is_stored_and_linked_to_the_activity(): void
    {
        Storage::fake();
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $response = $this->actingAs($organiser)
            ->post(route('operations.activities.documents.store', $activity), [
                'file_key' => $this->storeUploadedFile(UploadPurpose::ActivityDocument, 'invoice.pdf', (string) $activity->id),
                'file_name' => 'invoice.pdf',
            ]);

        $response->assertRedirect(route('operations.activities.show', $activity));

        $document = ActivityDocument::query()->firstOrFail();
        $this->assertSame($activity->id, $document->activity_id);
        $this->assertSame('invoice.pdf', $document->original_name);
        Storage::assertExists($document->path);
    }

    #[Test]
    public function when_a_manager_downloads_a_document_then_the_file_is_returned(): void
    {
        Storage::fake();
        $activity = Activity::factory()->create();
        $document = ActivityDocument::factory()->create([
            'activity_id' => $activity->id,
            'path' => 'activity-documents/invoice.pdf',
        ]);
        Storage::put($document->path, 'pdf contents');

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.documents.download', [$activity, $document]));

        $response->assertOk();
    }

    #[Test]
    public function when_an_unassigned_user_downloads_a_document_then_they_are_sent_home(): void
    {
        Storage::fake();
        $activity = Activity::factory()->create();
        $document = ActivityDocument::factory()->create(['activity_id' => $activity->id]);
        Storage::put($document->path, 'pdf contents');

        $response = $this->actingAs(User::factory()->create())
            ->get(route('operations.activities.documents.download', [$activity, $document]));

        $response->assertRedirect(route('home'));
    }

    #[Test]
    public function when_a_document_is_deleted_then_the_file_is_removed(): void
    {
        Storage::fake();
        $activity = Activity::factory()->create();
        $document = ActivityDocument::factory()->create([
            'activity_id' => $activity->id,
            'path' => 'activity-documents/quote.pdf',
        ]);
        Storage::put($document->path, 'pdf contents');

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->delete(route('operations.activities.documents.destroy', [$activity, $document]));

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertDatabaseMissing('activity_documents', ['id' => $document->id]);
        Storage::assertMissing($document->path);
    }

    #[Test]
    public function when_a_document_belongs_to_another_activity_then_the_request_returns_404(): void
    {
        Storage::fake();
        $activity = Activity::factory()->create();
        $otherActivity = Activity::factory()->create();
        $document = ActivityDocument::factory()->create(['activity_id' => $otherActivity->id]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->delete(route('operations.activities.documents.destroy', [$activity, $document]));

        $response->assertNotFound();
        $this->assertDatabaseHas('activity_documents', ['id' => $document->id]);
    }

    #[Test]
    public function when_an_organiser_requests_an_upload_url_then_it_is_scoped_to_the_activity(): void
    {
        $this->fakeUploadDisk();
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $response = $this->actingAs($organiser)->postJson(
            route('operations.activities.documents.upload-url', $activity),
            ['filename' => 'invoice.pdf', 'size' => 1024],
        );

        $response->assertOk();
        $response->assertJsonStructure(['key', 'url', 'headers']);

        $this->assertStringStartsWith(
            'activity-documents/incoming/'.$activity->id.'/',
            (string) $response->json('key'),
        );
    }

    #[Test]
    public function when_a_user_outside_the_activity_requests_an_upload_url_then_it_is_forbidden(): void
    {
        Storage::fake('local');
        $activity = Activity::factory()->create();

        $this->actingAs(User::factory()->create())
            ->postJson(
                route('operations.activities.documents.upload-url', $activity),
                ['filename' => 'invoice.pdf', 'size' => 1024],
            )
            ->assertForbidden();
    }

    #[Test]
    public function when_a_document_is_larger_than_five_megabytes_then_the_upload_url_is_rejected(): void
    {
        Storage::fake('local');
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->actingAs($organiser)
            ->postJson(
                route('operations.activities.documents.upload-url', $activity),
                ['filename' => 'invoice.pdf', 'size' => 5 * 1024 * 1024 + 1],
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('size');
    }

    #[Test]
    public function when_a_manager_opens_the_documents_section_then_only_file_upload_is_offered(): void
    {
        $activity = Activity::factory()->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSee('data-file-upload', false);
        $response->assertDontSee('name="type"', false);
        $response->assertDontSee('Document type');
    }
}
