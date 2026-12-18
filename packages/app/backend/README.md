# App Backend

The backend half of a Handlr app, built on [Handlr Backend](https://github.com/phillipsharring/handlr-mono/tree/main/packages/backend), a lightweight PHP middleware-style framework.

📖 **Documentation:** https://handlr.dev/backend/

## Installation

```bash
composer create-project phillipsharring/handlr-app my-project
```

A `post-create-project-cmd` runs `npm install` in the frontend half, so one command sets up both sides.

## Project Structure

```
app/                  Application code (PSR-4: App\)
  Auth/               Authentication (login, signup, logout, data layer)
  Events/             Event listener registration
  Users/              User CRUD handlers
  Roles/              Role & permission CRUD handlers
bootstrap.php         DI container setup, config loading, event registration
migrations/           Database migrations
seeds/                Database seeders
public/               Web root (index.php)
logs/                 Application logs
tests/                Pest test suite
```

## Configuration

Copy `.env.example` to `.env` and configure your database connection:

```
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=my_app
DB_USERNAME=root
DB_PASSWORD=
```

## Development

### Local Server
```bash
composer run dev
```
Starts PHP's built-in server at `http://localhost:8000`.

### Database
Run these from this `backend/` folder.

```bash
# run every pending migration
composer run migrate

# drop every table and run all the migrations again (development only)
composer run migrate:fresh

# run the seeders
composer run seed

# empty the seeded tables, then seed them again
composer run seed:fresh

# migrate:fresh, then seed:fresh
composer run fresh
```

Migrations only go forward; there's no rollback. To change a table that has shipped,
write a new migration.

### Code Generation
```bash
composer run make:migration CreateItemsTable
composer run make:record Item
composer run make:table ItemsTable
composer run make:handler CreateItem
composer run make:pipe PostCreateItem
composer run make:scaffold Item    # All of the above at once
```

### Tests
```bash
composer run test
```

## Architecture

This skeleton follows the Handlr convention of organizing code by **feature**, not by type:

```
app/
  Users/
    CreateUser/
      PostCreateUser.php         (Pipe  - HTTP layer)
      CreateUserHandler.php      (Handler  - business logic)
      CreateUserInput.php        (HandlerInput  - validated input)
    Read/
      GetUsersList.php           (Pipe  - list endpoint)
      GetOneUser.php             (Pipe  - detail endpoint)
    Data/
      UsersTable.php             (Table  - CRUD)
      UsersAdminQuery.php        (Query  - complex reads)
    Domain/
      UserRecord.php             (Record  - domain object)
```

**Pipes** handle HTTP (extract input, call handler, format response).
**Handlers** contain business logic (receive typed input, return result).
Routes wire pipes together in `app/routes.php`.

## What's Included

- User, role, and permission management (CRUD + assignment)
- Session-based authentication (login, logout, signup)
- CSRF protection with token rotation
- CORS handling (same-origin)
- Event system with listener registration
- Database migrations for users, roles, permissions, and sessions

## License

MIT
