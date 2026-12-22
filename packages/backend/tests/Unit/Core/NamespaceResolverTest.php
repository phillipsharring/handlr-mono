<?php

declare(strict_types=1);

namespace NamespaceResolverTest\Rules {
    use Handlr\Config\Config;
    use Handlr\Validation\Rules\BaseRule;

    /** A module rule: `not_banana`. */
    final class NotBananaRule extends BaseRule
    {
        public function validate(mixed $value, array $ruleArgs, array $data = []): bool
        {
            $this->errorMessage = 'The %s may not be banana.';
            return $value !== 'banana';
        }
    }

    /** A module rule that takes a service from the container. */
    final class ConfiguredRule extends BaseRule
    {
        public function __construct(private readonly Config $config) {}

        public function validate(mixed $value, array $ruleArgs, array $data = []): bool
        {
            $this->errorMessage = 'The %s is not the configured value.';
            return $value === $this->config->get('test.expected');
        }
    }
}

namespace NamespaceResolverTest\Clash {
    use Handlr\Validation\Rules\BaseRule;

    /** Shadows the framework's `email` rule: never allowed. */
    final class EmailRule extends BaseRule
    {
        public function validate(mixed $value, array $ruleArgs, array $data = []): bool
        {
            return true;
        }
    }
}

namespace {
    use Adbar\Dot;
    use Handlr\Config\Config;
    use Handlr\Core\Container\Container;
    use Handlr\Core\NamespaceResolver;
    use Handlr\Core\ServiceProvider;
    use Handlr\Core\ServiceProviderRegistry;
    use Handlr\Validation\Rules\EmailRule;
    use Handlr\Validation\Rules\Uuid7Rule;
    use Handlr\Validation\Sanitizers\StringSanitizer;
    use Handlr\Validation\Validator;
    use NamespaceResolverTest\Rules\NotBananaRule;

    final class NamespaceResolverTestProvider extends ServiceProvider
    {
        public function namespaces(): array
        {
            return ['rules' => ['NamespaceResolverTest\\Rules\\']];
        }
    }

    it('finds the framework classes with no namespaces added', function () {
        $resolver = new NamespaceResolver();

        expect($resolver->resolve('rules', 'email'))->toBe(EmailRule::class);
        expect($resolver->resolve('rules', 'uuid7'))->toBe(Uuid7Rule::class);
        expect($resolver->resolve('sanitizers', 'string'))->toBe(StringSanitizer::class);
    });

    it('turns snake_case names into StudlyCase classes in an added namespace', function () {
        $resolver = new NamespaceResolver(['rules' => ['NamespaceResolverTest\\Rules']]);

        expect($resolver->resolve('rules', 'not_banana'))->toBe(NotBananaRule::class);
        expect($resolver->namespaces('rules'))->toBe(['Handlr\\Validation\\Rules\\', 'NamespaceResolverTest\\Rules\\']);
    });

    it('fails loud on a name found nowhere, saying where it looked', function () {
        expect(fn() => (new NamespaceResolver())->resolve('rules', 'not_banana'))
            ->toThrow(LogicException::class, 'looked for NotBananaRule in Handlr\\Validation\\Rules\\');
    });

    it('fails loud when a name means two classes, even to replace a framework rule', function () {
        $resolver = new NamespaceResolver(['rules' => ['NamespaceResolverTest\\Clash\\']]);

        expect(fn() => $resolver->resolve('rules', 'email'))
            ->toThrow(LogicException::class, "'email' names more than one class in rules");
    });

    it('fails loud on an unknown kind, a non-list, a bad namespace or a bad name', function (Closure $build, string $message) {
        expect($build)->toThrow(InvalidArgumentException::class, $message);
    })->with([
        'kind' => [fn() => new NamespaceResolver(['rule' => ['A\\']]), "Unknown namespace kind 'rule'"],
        'not a list' => [fn() => new NamespaceResolver(['rules' => 'A\\']), 'must be a list'],
        'not a namespace' => [fn() => new NamespaceResolver(['rules' => ['app/Rules']]), 'Not a namespace'],
        'resolve kind' => [fn() => (new NamespaceResolver())->resolve('rule', 'email'), "Unknown namespace kind 'rule'"],
        'name' => [fn() => (new NamespaceResolver())->resolve('rules', '../email'), 'Not a valid name'],
    ]);

    it('is filled from the providers when they register, and bound for the container', function () {
        $container = new Container();
        $registry = new ServiceProviderRegistry($container);
        $registry->add(NamespaceResolverTestProvider::class);

        $registry->registerAll();

        expect($container->get(NamespaceResolver::class)->resolve('rules', 'not_banana'))->toBe(NotBananaRule::class);
    });

    it('lets a provider\'s rules work in a rules string, built by the container', function () {
        $container = new Container();
        $container->singleton(Config::class, new Config(new Dot(['test' => ['expected' => 'yes']])));
        $registry = new ServiceProviderRegistry($container);
        $registry->add(NamespaceResolverTestProvider::class);
        $registry->registerAll();

        $validator = $container->get(Validator::class);
        $result = $validator->validate(
            ['fruit' => 'banana', 'answer' => 'yes'],
            ['fruit' => ['required', 'not_banana'], 'answer' => ['configured']],
        );

        expect($result->errors())->toBe(['fruit' => 'The fruit may not be banana.']);
    });
}
