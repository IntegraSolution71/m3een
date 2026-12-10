<?php

namespace App\Modules\Identity\Authorization;

final readonly class Grant
{
    public function __construct(
        public string $permission,
        public string $scope,
        public ?string $branchId,
        public ?string $departmentId,
    ) {}
}
