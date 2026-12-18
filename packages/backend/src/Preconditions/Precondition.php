<?php

declare(strict_types=1);

namespace Handlr\Preconditions;

/**
 * A rule that must hold before something can happen ("can this happen right
 * now?"), no matter who is asking. Who may do it is a Policy's question.
 *
 * One precondition is one rule: build a class per rule, not a bag of `can*`
 * methods. The rule's subject and any dependencies come in through the
 * constructor; `check()` reports whether it holds.
 *
 * ```php
 * final class ChecklistUnderItemLimit implements Precondition
 * {
 *     public function __construct(
 *         private ChecklistRecord $checklist,
 *         private int $limit,
 *     ) {}
 *
 *     public function check(): ?Violation
 *     {
 *         return $this->checklist->itemCount() < $this->limit
 *             ? null
 *             : new Violation("This list is at its {$this->limit}-item limit.", 'item_limit');
 *     }
 * }
 * ```
 */
interface Precondition
{
    /**
     * @return Violation|null Null when the precondition holds; a Violation otherwise.
     */
    public function check(): ?Violation;
}
