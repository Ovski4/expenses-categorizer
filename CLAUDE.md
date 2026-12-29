# Expenses categorizer

A self-hosted Symfony app that imports bank statements, categorizes the transactions with rules and shows graphs.

Follow the guidelines: @docs/guidelines.md

## Commands

PHP only runs in Docker, there may be none on the host. The commands are in the [development guide](docs/development.md); add `-T` to `docker compose exec` when there is no terminal.

## Database

- The tests use the same database as the development app. Each test is rolled back, but a migration is not: to test a branch with a migration, or to run tests in parallel, create a temporary database, set `MYSQL_DATABASE`, and drop it afterwards.
- Migrations do not run by default, see `RUN_MIGRATIONS` in `docker-compose.yml`.
