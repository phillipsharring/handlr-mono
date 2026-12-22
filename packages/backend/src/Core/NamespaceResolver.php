<?php

declare(strict_types=1);

namespace Handlr\Core;

use InvalidArgumentException;
use LogicException;

/**
 * Finds a class from a kind and a short name: "which class is the rule
 * `not_disposable`?" It returns a class name and builds nothing; the container
 * builds. See ADR 0007.
 *
 * Each kind has a suffix and the framework's own namespace. Service providers
 * add namespaces through `ServiceProvider::namespaces()`; the app's own classes
 * come in the same way, through the app's providers. Only namespaces: Composer's
 * PSR-4 autoloading already knows where the files are.
 *
 * ```php
 * $resolver->resolve('rules', 'not_disposable');
 * // 'Handlr\Module\Auth\Validation\Rules\NotDisposableRule'
 * ```
 *
 * Fails loud: a name found nowhere throws, listing where it looked, and a name
 * found in two namespaces (the framework's included) throws, naming both.
 * Nothing replaces anything quietly.
 */
final class NamespaceResolver
{
    /**
     * The kinds there are: suffix, and the framework's namespace for that kind.
     */
    private const KINDS = [
        'rules' => ['suffix' => 'Rule', 'namespace' => 'Handlr\\Validation\\Rules\\'],
        'sanitizers' => ['suffix' => 'Sanitizer', 'namespace' => 'Handlr\\Validation\\Sanitizers\\'],
    ];

    /** @var array<string, list<string>> kind => namespaces, the framework's first */
    private array $namespaces = [];

    /** @var array<string, string> "kind:name" => class */
    private array $resolved = [];

    /**
     * @param array<string, list<string>> $namespaces kind => namespaces from the providers
     */
    public function __construct(array $namespaces = [])
    {
        foreach (self::KINDS as $kind => $definition) {
            $this->namespaces[$kind] = [$definition['namespace']];
        }

        foreach ($namespaces as $kind => $list) {
            if (!isset(self::KINDS[$kind])) {
                throw new InvalidArgumentException(
                    "Unknown namespace kind '{$kind}'. The kinds are: " . implode(', ', array_keys(self::KINDS)) . '.'
                );
            }
            if (!is_array($list) || !array_is_list($list)) {
                throw new InvalidArgumentException("The namespaces for '{$kind}' must be a list of namespaces.");
            }
            foreach ($list as $namespace) {
                if (!is_string($namespace) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*\\\\?$/', $namespace)) {
                    throw new InvalidArgumentException("Not a namespace, for '{$kind}': " . var_export($namespace, true));
                }
                $namespace = rtrim($namespace, '\\') . '\\';
                if (!in_array($namespace, $this->namespaces[$kind], true)) {
                    $this->namespaces[$kind][] = $namespace;
                }
            }
        }
    }

    /**
     * The class for `$name` of `$kind`: `('rules', 'not_disposable')` looks for
     * `NotDisposableRule` in every namespace registered for rules.
     *
     * @return class-string
     */
    public function resolve(string $kind, string $name): string
    {
        $key = "{$kind}:{$name}";
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        if (!isset(self::KINDS[$kind])) {
            throw new InvalidArgumentException(
                "Unknown namespace kind '{$kind}'. The kinds are: " . implode(', ', array_keys(self::KINDS)) . '.'
            );
        }

        $short = $this->studly($name) . self::KINDS[$kind]['suffix'];

        $found = [];
        foreach ($this->namespaces[$kind] as $namespace) {
            if (class_exists($namespace . $short)) {
                $found[] = $namespace . $short;
            }
        }

        if ($found === []) {
            throw new LogicException(
                "No {$kind} class for '{$name}': looked for {$short} in " . implode(', ', $this->namespaces[$kind]) . '.'
            );
        }

        if (count($found) > 1) {
            throw new LogicException(
                "'{$name}' names more than one class in {$kind}: " . implode(' and ', $found)
                . '. Give one of them another name.'
            );
        }

        return $this->resolved[$key] = $found[0];
    }

    /**
     * The namespaces searched for a kind, the framework's first.
     *
     * @return list<string>
     */
    public function namespaces(string $kind): array
    {
        return $this->namespaces[$kind] ?? throw new InvalidArgumentException("Unknown namespace kind '{$kind}'.");
    }

    /**
     * `not_disposable` → `NotDisposable`; `uuid7` → `Uuid7`; `email` → `Email`.
     */
    private function studly(string $name): string
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Not a valid name: '{$name}'.");
        }

        return str_replace('_', '', ucwords($name, '_'));
    }
}
