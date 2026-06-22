<?php

namespace Flytachi\Winter\S4w;

readonly class S4wFile
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $section,
        public string $mime,
        public string $size,
        public string $extension,
        public string $hash,
        public bool $deduplicated,
        public bool $isPublic,
        public string $createdAt,
        public ?string $privateUrl,
        public ?string $publicUrl
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'] ?? throw new \InvalidArgumentException('File id is required'),
            name: $data['name'] ?? throw new \InvalidArgumentException('File name is required'),
            section: $data['section'] ?? null,
            mime: $data['mime'] ?? throw new \InvalidArgumentException('File mime is required'),
            size: $data['size'] ?? throw new \InvalidArgumentException('File size is required'),
            extension: $data['extension'] ?? throw new \InvalidArgumentException('File extension is required'),
            hash: $data['hash'] ?? throw new \InvalidArgumentException('File hash is required'),
            deduplicated: $data['deduplicated'] ?? false,
            isPublic: $data['isPublic'] ?? false,
            createdAt: $data['createdAt'] ?? throw new \InvalidArgumentException('File createdAt is required'),
            privateUrl: $data['privateUrl'] ?? null,
            publicUrl: $data['publicUrl'] ?? null
        );
    }

    public function isImage(): bool
    {
        return in_array($this->mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);
    }
}
