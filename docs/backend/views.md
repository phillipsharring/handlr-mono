# Views

A **view** (or *template*) is a file that turns data into HTML on the server. Many
frameworks bring their own template language for this. Handlr doesn't: PHP is already a
templating language. A view is a `.php` file with HTML in it and `<?= ?>` where the data
goes.

You'll want views for server-rendered pages, and for HTML fragments that
[HTMX](https://htmx.org) swaps into a page. If your frontend works with JSON and
client-side templates instead (see [HTMX Patterns](/frontend/htmx)), you may not need
many.

## Where views live

In your app's `backend/resources/views/`. The name you use is the path inside that
folder, without `.php`: `'home'` is `resources/views/home.php`, `'checklists/item'` is
`resources/views/checklists/item.php`.

## A page with no data

`ViewPipe` renders one view and returns it as the response. The skeleton's home page is
one:

```php
// app/routes.php
$router->get('/', [new ViewPipe('home')]);
```

`ViewPipe` is the last pipe in a route: it answers, and nothing after it runs.

## A view with data

When the data comes from your app, render the view yourself in the route's pipe.
`View` takes the view's name and an array; each key becomes a variable in the view:

```php
final class GetChecklistPage implements Pipe
{
    public function __construct(
        // loaded and allowed by loads() + policy() on the route
        private ChecklistRecord $checklist,
    ) {}

    public function handle(
        Request $request,
        Response $response,
        array $args,
        callable $next,
    ): Response {
        $view = new View('checklists/show', ['checklist' => $this->checklist]);

        return $response->withHtml($view->render());
    }
}
```

```php
<!-- resources/views/checklists/show.php -->
<h1><?= Escape::html($checklist->name) ?></h1>
```

A view can render another view, a **partial**, for something that repeats:

```php
<ul>
    <?php foreach ($items as $item): ?>
        <?= (new View('checklists/item', ['item' => $item]))->render() ?>
    <?php endforeach ?>
</ul>
```

## Plain HTMX

You don't have to use JSON. HTMX's normal way of working, where the server sends HTML
and HTMX swaps it in, works as is:

```html
<div hx-get="/checklists/42/items" hx-trigger="load"></div>
```

Point that at a route whose pipe returns a rendered view, and the HTML lands in the
`<div>`. The frontend's JSON handling only applies to elements that ask for it with a
`handlebars-template` or `handlebars-array-template` attribute; every other response is
swapped in untouched. You can use both in one app, element by element.

## Escaping output

Validation cleans **input** (see [Validation](./validation)). Escaping **output** is a
separate job, done where the value lands in HTML, a URL or JavaScript, because the right
escaping depends on where it lands. For server-rendered views, that's `Escape`
(`Handlr\Views\Escape`):

```php
<h1><?= Escape::html($name) ?></h1>
<a href="/search?q=<?= Escape::url($query) ?>">Search</a>
```

| Method | Use it for |
|---|---|
| `html($value)` | text inside HTML: element content or a quoted attribute |
| `url($value)` | one piece of a URL, like a query value or a path segment |
| `js($value)` | a value in JavaScript: a string, number, boolean, `null` or array |
| `pdf($value)` | text for a PDF: swaps curly quotes for straight ones, drops other non-ASCII |

`js()` returns a complete JavaScript value, quotes included, so write it without quotes
around it. It works for strings, numbers, booleans, `null` and arrays, and it's safe inside
a `<script>` block or a quoted HTML attribute: `<`, `>`, `&` and both kinds of quote come
out escaped, so a value like `</script>` can't end the tag.

```php
<script>
    const name = <?= Escape::js($name) ?>;
    const settings = <?= Escape::js($settings) ?>;
</script>
```

**Why it's static.** Handlr injects services through the constructor almost everywhere.
`Escape` is one of the few exceptions, on purpose: it's called inside view
templates, which have no constructor to inject into, and it has no state or dependencies
to swap out. Each method is a pure function over one string, so `<?= Escape::html($name) ?>`
is the plainest way to write it.

**Not for JSON responses.** An API route returns data, not HTML, and `json_encode()` already
makes it valid JSON. Escaping HTML there would put `&amp;` and `&lt;` into the data
itself, and the browser would show them literally. In a Handlr frontend, the escaping
happens where the JSON becomes HTML: Handlebars escapes <code v-pre>{{name}}</code> for you. (Triple braces,
<code v-pre>{{{name}}}</code>, don't escape, so use them only for HTML you trust.)

Keeping input and output separate is deliberate: cleaning on input can't know where a
value will end up, and escaping for HTML at input time would garble it for every other
use.

## See also

- [Routing & Junctions](./routing): the routes that render views.
- [HTMX Patterns](/frontend/htmx): the JSON and client-side template approach.
- [Validation](./validation): cleaning input, the other half of the in/out split.
