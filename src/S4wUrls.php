<?php

namespace Flytachi\Winter\S4w;

readonly class S4wUrls
{
    public function __construct(
        public ?string $privateUrl,
        public ?string $publicUrl
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            privateUrl: $data['privateUrl'] ?? null,
            publicUrl: $data['publicUrl'] ?? null
        );
    }
}
