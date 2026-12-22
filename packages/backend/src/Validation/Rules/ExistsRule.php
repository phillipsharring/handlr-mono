<?php

declare(strict_types=1);

namespace Handlr\Validation\Rules;

use Handlr\Database\DbInterface;

/**
 * Validates that a value exists in a database table.
 *
 * Rule args: the table, then the column.
 *
 * Usage: `'exists|users,email'`, `'exists|posts,slug'`
 */
class ExistsRule extends BaseRule
{
    public function __construct(private readonly DbInterface $db) {}

    public function validate($value, array $ruleArgs = [], array $data = []): bool
    {
        // The rule string `exists|users,email` parses to ['users' => true, 'email' => true].
        $names = array_keys(array_filter($ruleArgs, fn($arg) => $arg === true));
        if (count($names) !== 2) {
            throw new RuleException("The exists rule takes a table and a column: 'exists|users,email'.");
        }
        foreach ($names as $name) {
            if (!is_string($name) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                throw new RuleException('Not a table or column name: ' . var_export($name, true));
            }
        }
        [$table, $column] = $names;

        $count = (int)$this->db->execute("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?", [$value])->fetchColumn();

        if ($count === 0) {
            $this->errorMessage = 'The %s does not exist.';
            return false;
        }

        return true;
    }
}
