<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityDocument>
 */
class ActivityDocumentFactory extends Factory
{
    protected $model = ActivityDocument::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'activity_expense_id' => null,
            'path' => 'activity-documents/'.fake()->uuid().'.pdf',
            'disk' => 'local',
            'original_name' => 'invoice.pdf',
            'uploaded_by' => null,
            'uploaded_by_name' => fake()->name(),
        ];
    }
}
