<?php

declare(strict_types=1);

namespace Handlr\Validation\Rules;

use Handlr\Core\Container\Container;
use Handlr\Core\Container\ContainerInterface;
use Handlr\Validation\ValidationException;

/**
 * Factory for creating rule validators.
 *
 * Maps rule names to rule classes: `'string'` → `StringRule::class`
 *
 * Rules are built by the app's container, so a rule that needs a service gets
 * it injected (`unique` and `exists` take the Db). The container autowires this
 * factory with itself. Built by hand with no container, as unit tests do, the
 * rules that need no services still work.
 */
final class RuleValidatorFactory
{
    private const RULES_NAMESPACE = 'Handlr\\Validation\\Rules\\';

    public function __construct(private readonly ?ContainerInterface $container = null) {}

    /**
     * Create a rule validator instance.
     *
     * @param string $ruleName Rule name (e.g., 'string', 'email', 'required')
     * @param string $field    Field name being validated
     *
     * @throws ValidationException If rule class doesn't exist
     */
    public function create(string $ruleName, string $field): RuleValidator
    {
        $ruleValidatorClass = self::RULES_NAMESPACE . ucfirst($ruleName) . 'Rule';

        if (!class_exists($ruleValidatorClass)) {
            throw new ValidationException("Validator for $ruleName not found.");
        }

        /** @var BaseRule $ruleValidator */
        $ruleValidator = ($this->container ?? new Container())->get($ruleValidatorClass);
        $ruleValidator->setField($field);

        return $ruleValidator;
    }
}
