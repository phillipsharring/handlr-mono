<?php

declare(strict_types=1);

namespace Handlr\RecordLoading;

use Handlr\Policies\PolicyAction;

/**
 * Route metadata declaring which record a route loads, and optionally the policy
 * action to consult before the handler runs.
 *
 * Attach it to a route:
 *
 * ```php
 * $router->delete('/checklists/{id:uuid}', [DeleteChecklist::class],
 *     new Loads(ChecklistRecord::class, ChecklistAction::Delete));
 * ```
 *
 * The record's Table and Policy are looked up from the {@see RecordRegistry},
 * so routes only name the record type and the action.
 */
final class Loads
{
    /**
     * @param class-string      $record The record type to load and bind.
     * @param PolicyAction|null  $action When set, the record's policy is consulted
     *                                   with it and a denial short-circuits the request.
     * @param string             $param  Route param holding the id (default 'id').
     */
    public function __construct(
        public readonly string $record,
        public readonly ?PolicyAction $action = null,
        public readonly string $param = 'id',
    ) {}
}
