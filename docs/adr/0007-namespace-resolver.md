# ADR 0007: Classes found by name come from providers' namespaces (`NamespaceResolver`)

- **Status:** Accepted 2026-12-22 (ships in 0.25.0)
- **Date:** 2026-12-22
- **Deciders:** Phillip Harrington (with Claude)
- **Relates to:** `0006-auth-module.md` (the auth module's signup checks are what
  exposed this). Service providers are described on the
  [Service Providers](/backend/service-providers) page.

---

## Context

The validator turns a rule string into a class by convention: `email` becomes
`Handlr\Validation\Rules\EmailRule`, and the rule's sanitizer `EmailSanitizer` in
`Handlr\Validation\Sanitizers\`. Two factories do the lookup, `RuleValidatorFactory` and
`SanitizerFactory`, and each has its namespace hard-coded. Nothing outside the framework
can add a rule. So the auth module's checks (disposable domains, dot-padded Gmail,
reserved usernames) couldn't be rules, and step 2 of ADR 0006 grew a second validation
system beside the real one (`EmailRule`, `EmailRules`, `Violation`). reuselists had the
same gap and called its checks by hand from handlers.

Reading the code around it turned up more:

- **Dependencies that look optional but aren't.** `RuleValidatorFactory` takes
  `?ContainerInterface` and falls back to `new Container()`: an empty container that
  can autowire but has none of the app's bindings. `SanitizerFactory` always uses one.
  `ValidatedInput` takes `?Validator` and throws when it's missing.
- **One job too many.** The factories do two things: find a class from a short name,
  and build it. The container already builds. The finding is what's missing, and it
  isn't specific to validation.
- **The validator keeps state.** `validate()` adds to `$errors` and `$sanitized` and
  never resets them. `ValidatedInputFactory` holds one `Validator`, so two inputs built
  in one request share it: the second sees the first's errors, and the first's
  `sanitized()` reads the second's values. In worker mode it would cross requests.
- **`unique` and `exists` don't work.** They destructure their arguments by position
  (`[$table, $column] = $ruleArgs`) but the parser gives them keys (`table`, `column`);
  a value that passes then looks for a `UniqueSanitizer`, which doesn't exist, and
  throws; the value is put into a `sprintf` format; the table and column go into SQL
  unquoted. No app uses either, which is how nobody noticed.

## Decision

Settled in discussion on 2026-12-21:

1. **`NamespaceResolver`**, a small service: "here's a kind and a short name, which
   class is it?" `resolve('rules', 'not_disposable')` converts the name to StudlyCase,
   adds the kind's suffix, and checks each namespace registered for that kind. It
   returns a class name; it builds nothing. Results are cached for the life of the
   object.
2. **It fails loud.** Not found: throws, listing the namespaces it searched. Found in
   more than one namespace (the framework's included): throws, naming both. Nobody
   wins quietly; the same stance as handlr-build on route collisions.
3. **Providers declare namespaces.** `ServiceProvider::namespaces()` returns
   `['rules' => ['Handlr\Module\Auth\Validation\Rules\']]`. Only namespaces: Composer's
   PSR-4 autoloading already maps them to files, so no paths anywhere.
4. **The app is not special.** Its own rules live under a namespace its own provider
   declares (`AppServiceProvider`, or `SomeDomainServiceProvider`); there is no built-in
   `App\` search.
5. **Delivered like everything else providers declare.** `routes()` goes into the
   Router, `events()` into the EventManager, `migrationPaths()` into the migration
   runner. `namespaces()` goes into the resolver. The resolver never sees the
   registry, and the validator never sees either.
6. **The two factories go.** `Validator` takes `NamespaceResolver` and
   `ContainerInterface`, both required. It asks the resolver for a class name and the
   container for the instance. A rule that needs `Db` or `AuthConfig` gets the app's.
7. **Name conversion is StudlyCase**: `not_disposable` → `NotDisposableRule`. Existing
   rule names (`email`, `uuid7`, `confirmed`) resolve as before.
8. **The `??` fallbacks go.** No `?ContainerInterface $container = null`, no
   `new Container()` inside the framework.

## Questions, as answered 2026-12-22

1. **Kinds:** fixed (a).
2. **Replacing a framework rule:** no. Don't like a built-in rule? Write your own with
   another name, or open a pull request.
3. **Sanitizers:** the rule names its own (a), and a rule with no sanitizer keeps the
   value an earlier rule cleaned.
4. **Validator state:** a result object (a). `ValidatesRules::runValidation()` keeps
   the result, and `ValidatedInput::sanitized()` reads from it.
5. **`ValidatedInput` without a validator:** stays optional (b).
6. **`unique` and `exists`:** the obvious bugs fixed now; `except` and the module's own
   availability rules later.
7. **Filling the resolver:** in `registerAll()` (a).

The options as they were put:

### 1. Which kinds exist?

**(a)** A fixed set defined by the framework, each with its suffix: `rules` → `Rule`,
`sanitizers` → `Sanitizer`. A provider naming any other kind fails at boot.
**(b)** Open: any kind, with the suffix passed by whoever resolves.

*Recommend (a).* A misspelled kind fails at boot instead of never being searched.
A new kind is one line in the framework when something needs it.

### 2. Can a module replace a framework rule?

Under decision 2, a module shipping its own `EmailRule` makes `email` ambiguous, so
validation throws. The alternative is an override order (app, then modules, then
framework).

*Recommend: no replacing.* A stricter email check gets a new name (`strict_email`),
and every rules string still means what it says. This matches the parked "whose wins"
note in `BACKLOG.md`, which also leaned against quiet precedence.

### 3. How does a rule find its sanitizer?

Today every rule needs a sanitizer of the same name, except those listed in
`RULES_WITHOUT_SANITIZATION` (`required`, `confirmed`, `date`, `array`, `in`, `json`)
or renamed in `SANITIZER_SUBSTITUTIONS` (`uuid` → `string`). Both lists live in the
validator, so a module rule like `not_disposable` would throw "Sanitizer for
not_disposable not found", and a module couldn't add to either list.

- **(a)** The rule says which sanitizer it wants: `RuleValidator::sanitizer(): ?string`,
  `null` in `BaseRule`. `StringRule` returns `'string'`, `UuidRule` `'string'`,
  `EmailRule` `'email'`, and so on. Both lists go.
- **(b)** Look for a sanitizer with the rule's name; if none exists, pass the value
  through.
- **(c)** Keep the lists and let providers add to them.

*Recommend (a).* The rule knows; nothing is matched by name; a missing sanitizer the
rule asked for still fails loud. (b) would turn a misnamed sanitizer into silently
unsanitized input.

One behavior to decide with it: today a rule without a sanitizer writes the **raw**
value into `sanitized`, overwriting what an earlier rule cleaned. In
`['string', 'in|a,b']`, `in` replaces the trimmed string with the untrimmed one.
*Recommend: a rule with no sanitizer leaves the sanitized value as it is.*

### 4. How does each input get its own validator?

- **(a)** `validate()` returns a result object (`errors()`, `sanitized()`), and the
  `Validator` keeps no state. `ValidatedInput` holds its result. The Validator can be
  shared, even as a singleton.
- **(b)** `ValidatedInputFactory` asks the container for a new `Validator` for each
  input.
- **(c)** `validate()` clears its state first.

*Recommend (a).* It removes the class of bug instead of working around it. (c) doesn't
fix it: input 1's `sanitized()` would still read input 2's values. The visible change
for apps is small: inputs call `$this->sanitized('x')` and `runValidation()`, which
keep working. binder-quest overrides `getValidator()` in five inputs and needs a look.

### 5. Should `ValidatedInput` require a validator?

Decision 8 says no nullable dependencies, but this one has callers. Apps build inputs
without a validator all the time, for data they already trust: a pipe passing a route
id (`new DeleteDialogNodeInput(['id' => $id])`), a handler calling another handler, a
listener. The apps have about 30 `new SomeInput([...])` calls like these (binder-quest's
inputs use the `ValidatesRules` trait directly rather than extending `ValidatedInput`).

- **(a)** Required. Trusted-data inputs either go through the factory too, or become
  plain `HandlerInput` classes with typed constructors.
- **(b)** Leave it optional, since an input that's never validated never touches it.
- **(c)** Split: `ValidatedInput` requires one; a separate base for inputs built from
  trusted data.

*Recommend (b) for 0.25*, with the throw kept as it is, and look at (c) separately.
It's a different question from this ADR's, and it touches every app.

### 6. What happens to `unique` and `exists`?

The auth module needs "is this email taken, apart from by me?" for profile changes.
Ids are `BINARY(16)`, so excluding a row means knowing how the table stores ids.

- **(a)** Fix the bugs (keyed arguments, quoted identifiers, message without the
  value) and add an `except` argument that handles binary UUIDs.
- **(b)** Fix the bugs; leave `except` out. Modules write their own rules for
  domain-specific checks (`username_available`, `email_available`), which can use their
  own Table classes. That is now possible, which is the point of this ADR.
- **(c)** Remove both.

*Recommend (b).* A generic rule that has to guess how a table stores ids is the kind of
helper that's almost right everywhere.

### 7. Where is the resolver filled?

- **(a)** In `registerAll()`: the registry binds a `NamespaceResolver` singleton built
  from every provider's `namespaces()`. Each app's `bootstrap.php` stays as it is.
- **(b)** A new line in `bootstrap.php`, beside `applyEvents()`:
  `$registry->applyNamespaces($container->get(NamespaceResolver::class))`. Consistent
  with events, but all seven apps and the skeleton change, and an app that misses the
  line can't resolve any module rule.

*Recommend (a).* Namespaces are bindings, and `register()` is the phase for bindings.

## Consequences

- The auth module's checks become ordinary `BaseRule` classes named in rules strings
  (`'email' => ['required', 'email', 'not_disposable', 'gmail_dots']`), with
  `auth.checks` choosing which go into the string. `EmailRule`, `EmailRules` and
  `Violation` are deleted from the module, and the checks leave the handlers.
- handlr-module-auth requires handlr-backend 0.25. It isn't published, so nothing
  breaks.
- `RuleValidatorFactory` and `SanitizerFactory` are removed. Nothing outside the
  framework's own tests uses them (checked in all seven apps and the modules).
- With 4(a), `Validator::validate()` returns a result instead of a bool. Apps call it
  through `ValidatedInput`, so the change mostly stays inside the framework.

## Plan

1. Answer the questions above.
2. Framework, on a mono branch: `NamespaceResolver`, `ServiceProvider::namespaces()`,
   the validator changes, `unique`/`exists`, tests, docs, CHANGELOG. Ships in 0.25.
3. Module: rules instead of `EmailRule`s; require 0.25.
4. Then ADR 0006 step 3 (the skeleton switches to the module).
