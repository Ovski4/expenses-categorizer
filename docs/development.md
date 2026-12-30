# Development

Install the app with the [quick start](../README.md#quick-start) first.

## Tests and linters

```bash
docker compose exec php php vendor/bin/phpunit
docker compose exec php php bin/console cache:warmup --env=test # once, PHPStan reads it
docker compose exec php composer lint
docker compose exec php composer fix:style # rewrites the files to match the coding standard
```

The linters are php-cs-fixer (`@Symfony` standard), PHPStan (level 5) and the YAML, Twig and container checks of Symfony. Both workflows run on every push.

## Xdebug

```bash
XDEBUG=TRUE docker compose up -d --build
```

## Demo data

```bash
docker compose exec php php bin/console doctrine:fixtures:load --group=demo
```

This **empties the database**, then loads invented accounts, rules and transactions up to today. The last days are left to categorize, to try the rules. The data is in [DemoFixtures](../src/DataFixtures/DemoFixtures.php).

## Import a dump

```bash
docker compose exec -T mysql mysql -uexpenses_categorizer -pexpenses_categorizer expenses_categorizer < dump.sql
```

## Upgrade from MySQL 5.7

MySQL 9.7 cannot open the files of MySQL 5.7, so it uses a new volume, empty at first. Installed the app before this change? Dump the database **before pulling it**:

```bash
docker compose stop nginx php
docker compose exec -T mysql mysqldump -uroot -ptoor --single-transaction --default-character-set=utf8mb4 expenses_categorizer > dump.sql
tail -n 1 dump.sql # must start with "-- Dump completed"
```

Pull the change, then load the dump:

```bash
docker compose up -d --wait mysql
docker compose exec -T mysql mysql -uexpenses_categorizer -pexpenses_categorizer --default-character-set=utf8mb4 expenses_categorizer < dump.sql
docker compose run --rm php php bin/console doctrine:migrations:migrate --no-interaction
docker compose up -d
```

The former volume is left untouched: to go back, check out the previous version and start it again. Once everything works, find it with `docker volume ls` (its name ends with `_mysql`) and remove it.

## Add a bank

Create a class extending [AbstractFileParser](../src/Services/FileParser/AbstractFileParser.php) in `src/Services/FileParser`. It is registered automatically and appears in the import page.

| Method | Returns |
| --- | --- |
| `getName()` | The name used in the urls, like `hello-bank` |
| `getLabel()` | The name shown to the user |
| `getFileType()` | `pdf` or `csv` |
| `getAllowedMimeTypes()` | The mime types accepted for the upload |
| `extractsAccountsFromFile()` | `false` to let the user choose the account |
| `parse()` | The [transactions](../src/Entity/Transaction.php) found in the file |

Add its logo as `public/images/logo-<name>.svg`.

[NbcCsvCheckingOrSavingsAccountParser](../src/Services/FileParser/NbcCsvCheckingOrSavingsAccountParser.php) is an example for a CSV file. PDF statements are read by a separate service, [account-statement-parsers](https://github.com/Ovski4/account-statement-parsers).
