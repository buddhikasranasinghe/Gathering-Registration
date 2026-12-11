<?php

declare(strict_types=1);

namespace App\Identity\UseCases\Requests;

use App\Identity\Entities\UserRole;

final readonly class CreateUserRequest
{
    /**
     * @param  array<int, UserRole>  $roles
     */
    public function __construct(
        public string $name,
        public ?string $nickname,
        public string $email,
        public array $roles,
        public ?int $batchId,
    ) {}
}
