# Validation

**Validation** checks that input has the right shape before you use it: the required
fields are there, an email looks like an email, a number is in range. **Sanitizing**
then cleans the value that passed: trims it, casts it to the right type.

Every app takes input from people, and input from people is wrong all the time, so this
is in the framework. Validation answers one question, "is this input well formed?" It
doesn't answer "may this user do this?" ([Authorization](./authorization)) or "can this
happen right now?" ([Preconditions](./preconditions)).

The `Validator` (`src/Validation/Validator.php`) checks and sanitizes raw input
against a rule set, then hands your handler a clean, typed shape. It runs in the pipe
layer, before the handler, so a handler never sees unvalidated data.

## Rule syntax

Each field gets an **array** of rules, checked in order:

```php
$rules = [
    'email'    => ['required', 'email'],
    'name'     => ['required', 'string|trim,max:120'],
    'age'      => ['nullable', 'int|min:0'],
    'role'     => ['required', 'in|admin,editor,viewer'],
    'password' => ['required', 'string|min:8,max:255', 'confirmed'],
];
```

Inside one rule, `|` separates the rule's name from its arguments, and commas separate
the arguments:

| Rule string | Name | Arguments |
|---|---|---|
| `'email'` | `email` | none |
| `'string\|trim,max:120'` | `string` | `trim` (a flag), `max` = 120 |
| `'int\|min:0'` | `int` | `min` = 0 |
| `'in\|admin,editor,viewer'` | `in` | the allowed values |
| `'exists\|users,id'` | `exists` | table `users`, then column `id` |

An argument with a colon is a named value (`max:120`); one without is a flag or a plain
value (`trim`, `admin`).

> [!IMPORTANT] Not Laravel
> If you've used Laravel, two things look familiar and aren't. Each field takes an
> array, not one string joined with `|`: `'required|email'` is a type error, write
> `['required', 'email']`. And `|` only ever separates a rule from its arguments.

`confirmed` checks the field against `{field}_confirmation`, so `password` above must
match `password_confirmation`.

## Running it

```php
$result = $validator->validate($data, $rules);   // a ValidationResult

$result->isValid();            // bool
$result->errors();             // ['field' => 'message', ...]
$result->sanitized('email');   // the cleaned value
$result->sanitized();          // all cleaned values
```

The `Validator` keeps nothing between calls: each `validate()` returns its own
result, so one validator serves every input in a request.

After a value passes a rule, it's **sanitized** the way that rule says: `int` casts to
an int, `email` strips characters an email can't hold, and `string|trim` trims. Strings
are only trimmed when you ask with `trim`. Rules with no sanitizer (`required`,
`confirmed`, `date`, `array`, `in`, `json`, `min`, `exists`, `unique`) leave the value
as an earlier rule cleaned it: in `['string|trim', 'in|a,b']`, the value stays trimmed.

## `nullable` and defaults

- `nullable`: the field may be absent or empty. When it is, the other rules are
  skipped.
- `default|<value>`: with `nullable`, the value to use when the field is absent, cast to
  the field's type (`int`, `float`, `bool`, `string` or `array`).

```php
'per_page' => ['nullable', 'int|min:1,max:100', 'default|25'],
```

## Built-in rules

| Rule | Checks |
|---|---|
| `required` | present and non-empty |
| `nullable` | allows absent / null |
| `string` (`min`, `max`, `trim`) | a string, optional length bounds; `trim` trims it |
| `int` / `float` (`min`, `max`) | numeric, optional bounds |
| `bool` | accepts `true/false/yes/no/1/0/y/n` |
| `array` | an array (or a JSON string) |
| `json` | valid JSON |
| `email` / `url` | format |
| `date` (`format`) | a date in `format` (default `Y-m-d`): `date\|format:m/d/Y` |
| `in` | one of `in\|a,b,c` |
| `min` | numeric minimum: `min\|5` |
| `confirmed` | matches `{field}_confirmation` |
| `uuid` / `uuid7` | a UUID (v7) |
| `exists` / `unique` | the value is / isn't already in a table column: `unique\|users,email` (table, then column) |

## Writing a rule

A rule is any class that implements `RuleValidator`. Extending `BaseRule` is the short
way: it fills in everything but `validate()`. Its name in a rules string is the class name
without `Rule`, in snake_case: `NotDisposableRule` is `not_disposable`.

Rules don't need to build on each other. Each one checks one thing, and a field stacks
them: `['required', 'email', 'not_disposable', 'unique|users,email']` runs them in order
and stops at the first that fails.

```php
namespace App\Validation\Rules;

use Handlr\Validation\Rules\BaseRule;

final class NotDisposableRule extends BaseRule
{
    public function __construct(private readonly DisposableDomains $domains) {}

    public function validate(mixed $value, array $ruleArgs, array $data = []): bool
    {
        if ($this->domains->contains((string)$value)) {
            $this->errorMessage = 'Please use an address that will still work next week.';
            return false;
        }
        return true;
    }
}
```

- The container builds it, so the constructor can ask for services.
- `$data` is the whole input, for rules that compare fields.
- `sanitizer()` names the sanitizer to run after it passes (`'string'`); the default,
  `null`, runs none.
- The validator finds it once its namespace is declared in a service provider:
  [Your own rules and sanitizers](./service-providers#your-own-rules-and-sanitizers).

## In a HandlerInput

An input class extends `ValidatedInput`. It already has the constructor every input
takes (the request data and a validator), so your class only declares its fields and how
to check them:

```php
final class CreateChecklistInput extends ValidatedInput
{
    public string $name = '';

    public function validate(): array
    {
        $errors = $this->runValidation([
            'name' => ['required', 'string|trim,max:120'],
        ]);

        if ($errors === []) {
            $this->name = $this->sanitized('name');
        }

        return $errors;
    }
}
```

`validate()` returns the errors, empty when everything passed. Only then does it copy
the values in, and it takes them from `sanitized()`, not from the raw request data: with
`'  Groceries  '` in the request, `$input->name` is `'Groceries'`, because the rule said
`trim`. A handler only ever sees values that passed their rules.

A field with no rules, like a checkbox, can still be read from the raw data in
`$this->body`. `ValidatedInput` also gives you `has(string $field)`, useful for **partial updates**
where you only validate and apply the fields that were actually sent.

A pipe usually builds this via `ValidatedInputFactory` (which merges JSON body + route
params + server-set fields, later ones winning, and returns `[$input, $errors]`); if `$errors` is
non-empty it returns a `422` with `Presenter::validationError($message, $errors)`.
See [Core Concepts](./concepts#handlerinput) and [API Responses](./api-responses).

## Escaping output

Validation cleans what comes **in**. Making a value safe to print, in HTML, a URL or
JavaScript, is a separate job done where it goes **out**, and it has its own name:
escaping. See [Views: escaping output](./views#escaping-output).

## See also

- [Core Concepts](./concepts): where validation sits in the request flow.
- [API Responses](./api-responses): turning `errors()` into a `422` envelope.
- [Database](./database): the `exists` / `unique` rules query through `Db`.
