<?php

namespace Flytachi\Winter\S4w;

use JsonSerializable;

final readonly class PMeta implements JsonSerializable
{
    /**
     * @param int $current Current page number (1-based). `>= 1`.
     * @param int $size Page size that was requested. `>= 1`.
     * @param int $total Total number of items in the underlying set.
     * @param int $pages Total number of pages. `0` when `$total === 0`.
     * @param int|null $previous Previous page number, or `null` on the first page.
     * @param int|null $next Next page number, or `null` on the last page.
     */
    public function __construct(
        public int $current,
        public int $size,
        public int $total,
        public int $pages,
        public ?int $previous,
        public ?int $next,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'current'  => $this->current,
            'size'     => $this->size,
            'total'    => $this->total,
            'pages'    => $this->pages,
            'previous' => $this->previous,
            'next'     => $this->next,
        ];
    }
}
