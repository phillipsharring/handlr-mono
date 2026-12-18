<?php

declare(strict_types=1);

namespace Handlr\RecordLoading;

use Handlr\Database\Record;
use Handlr\Database\Table;

/**
 * Default RecordLoader: a thin `findById()`-or-throw over a Table gateway.
 */
final class TableRecordLoader implements RecordLoader
{
    /**
     * @template T of Record
     *
     * @param Table<T>   $table
     * @param int|string $id
     *
     * @return T
     *
     * @throws RecordNotFound
     */
    public function load(Table $table, int|string $id): Record
    {
        $record = $table->findById($id);

        if ($record === null) {
            throw new RecordNotFound(
                sprintf('No %s found for id "%s".', $table::class, (string) $id)
            );
        }

        return $record;
    }
}
