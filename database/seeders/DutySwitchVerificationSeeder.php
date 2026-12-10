<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

final class DutySwitchVerificationSeeder extends Seeder
{
    /**
     * Seed users and activities that cover every duty-switching combination.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);
        $this->call(BatchSeeder::class);

        $batch40 = $this->batch('40');
        $batch39 = $this->batch('39');

        $superAdmin = $this->user(
            name: 'Duty Switch — Super Admin',
            email: 'duty.super@example.test',
            role: UserRole::SuperAdmin,
        );

        $mainTreasurer = $this->user(
            name: 'Duty Switch — Main Treasurer',
            email: 'duty.main@example.test',
            role: UserRole::MainTreasurer,
        );

        $batchTreasurer40 = $this->user(
            name: 'Duty Switch — Treasurer Batch 40',
            email: 'duty.batch40@example.test',
            role: UserRole::Admin,
            batch: $batch40,
        );

        $batchTreasurer39 = $this->user(
            name: 'Duty Switch — Treasurer Batch 39',
            email: 'duty.batch39@example.test',
            role: UserRole::Admin,
            batch: $batch39,
        );

        $organiser = $this->user(
            name: 'Duty Switch — Organiser',
            email: 'duty.organiser@example.test',
            role: UserRole::User,
        );

        $superAndMain = $this->user(
            name: 'Duty Switch — Super Admin + Main Treasurer',
            email: 'duty.super-main@example.test',
            role: UserRole::SuperAdmin,
            roles: [UserRole::SuperAdmin, UserRole::MainTreasurer],
        );

        $superAndOrganiser = $this->user(
            name: 'Duty Switch — Super Admin + Organiser',
            email: 'duty.super-organiser@example.test',
            role: UserRole::SuperAdmin,
            roles: [UserRole::SuperAdmin],
        );

        $mainAndOrganiser = $this->user(
            name: 'Duty Switch — Main Treasurer + Organiser',
            email: 'duty.main-organiser@example.test',
            role: UserRole::MainTreasurer,
            roles: [UserRole::MainTreasurer],
        );

        $batchAndOrganiser = $this->user(
            name: 'Duty Switch — Batch Treasurer + Organiser',
            email: 'duty.batch-organiser@example.test',
            role: UserRole::Admin,
            batch: $batch40,
            roles: [UserRole::Admin],
        );

        $counter = $this->user(
            name: 'Duty Switch — Counter',
            email: 'duty.counter@example.test',
            role: UserRole::Counter,
        );

        $allDuties = $this->user(
            name: 'Duty Switch — All Duties',
            email: 'duty.all@example.test',
            role: UserRole::SuperAdmin,
            batch: $batch40,
            roles: [UserRole::SuperAdmin, UserRole::MainTreasurer, UserRole::Admin, UserRole::Counter],
        );

        $operationsOnly = Activity::query()->firstOrCreate(
            ['name' => 'Duty Switch — Organiser Activity'],
            [
                'scheduled_at' => Carbon::parse('2026-12-10')->toDateString(),
                'budget_amount' => '15000.00',
                'created_by' => $superAdmin->getKey(),
                'notes' => 'Seeded for duty switch verification.',
            ],
        );

        $sharedActivity = Activity::query()->firstOrCreate(
            ['name' => 'Duty Switch — Shared Activity'],
            [
                'scheduled_at' => Carbon::parse('2026-12-12')->toDateString(),
                'budget_amount' => '25000.00',
                'created_by' => $superAdmin->getKey(),
                'notes' => 'Seeded for duty switch verification.',
            ],
        );

        $operationsOnly->organisers()->syncWithoutDetaching([
            $organiser->getKey(),
            $superAndOrganiser->getKey(),
            $mainAndOrganiser->getKey(),
            $batchAndOrganiser->getKey(),
            $allDuties->getKey(),
        ]);

        $sharedActivity->organisers()->syncWithoutDetaching([
            $organiser->getKey(),
            $allDuties->getKey(),
            $mainTreasurer->getKey(),
        ]);
    }

    /**
     * @param  list<UserRole>  $roles
     */
    private function user(
        string $name,
        string $email,
        UserRole $role,
        ?Batch $batch = null,
        array $roles = [],
    ): User {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'role' => $role,
                'batch_id' => $batch?->getKey(),
                'email_verified_at' => now(),
            ],
        );

        $user->forceFill([
            'name' => $name,
            'role' => $role,
            'batch_id' => $batch?->getKey(),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $user->syncRoles($roles === [] ? [$role] : $roles);

        return $user->fresh();
    }

    private function batch(string $name): Batch
    {
        return Batch::query()->firstOrCreate(
            ['name' => $name],
            ['excel_mapper_name' => $name],
        );
    }
}
