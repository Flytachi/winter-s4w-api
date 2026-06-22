<?php

namespace Flytachi\Winter\S4w;

use JsonSerializable;

/**
 * The `TItem` parameter is inferred by static analyzers from the factory call,
 * so callers get precise IDE completion on `$result->data[*]` without runtime
 * cost.
 *
 * @template TItem
 */
final readonly class PResult implements JsonSerializable
{
    /**
     * @param PMeta $meta Page-centric pagination metadata.
     * @param list<TItem> $data Current page items, after the optional `$mapper`
     *                          has been applied.
     */
    public function __construct(
        public PMeta $meta,
        public array $data,
    ) {
    }

    public function jsonSerialize(): array
    {
        return [
            'meta' => $this->meta,
            'data' => $this->data,
        ];
    }
}
