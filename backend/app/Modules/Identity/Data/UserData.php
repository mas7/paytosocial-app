<?php

namespace App\Modules\Identity\Data;

final readonly class UserData
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $image,
    ) {}
}
