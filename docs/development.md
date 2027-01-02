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

## Release

```bash
git tag v1.2.3 && git push origin v1.2.3
```

The tag must be on master. Once the tests and the linters pass, the images are pushed to Docker Hub and the deployment pipeline is triggered on GitLab. It needs the secrets `GITLAB_TRIGGER_TOKEN` and `GITLAB_PROJECT_ID` in the `ci` environment.
