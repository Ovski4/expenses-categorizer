# Expenses categorizer

![Tests](https://github.com/Ovski4/expenses-categorizer/actions/workflows/run-phpunit-and-build-coverage-report.yml/badge.svg) [![Coverage](https://coveralls.io/repos/github/Ovski4/expenses-categorizer/badge.svg?branch=master)](https://coveralls.io/github/Ovski4/expenses-categorizer?branch=master)

**Know where your money goes.** Import your bank statements, let your rules categorize them, and see what you spend, save and own.

Self-hosted: your bank data stays on your server.

![A year of revenues and expenses, by month and by category](docs/images/year.png)

## How it works

| 1. Import your statements | 2. Categorize with rules |
| --- | --- |
| ![Choice of the bank to import from](docs/images/import.png) | ![List of the categorization rules](docs/images/rules.png) |
| **3. Review your transactions** | **4. Follow each month** |
| ![List of the transactions by day](docs/images/transactions.png) | ![Spending of the month compared to the average](docs/images/month.png) |

## On your phone too

<p align="center">
  <img src="docs/images/mobile-year.png" width="30%" alt="Graphs of the year on a phone">
  <img src="docs/images/mobile-transactions.png" width="30%" alt="Transactions on a phone">
  <img src="docs/images/mobile-assets.png" width="30%" alt="Assets on a phone">
</p>

## Features

- **Banks:** Boursorama, Caisse d'Épargne, Crédit Mutuel, Fortuneo, N26 (PDF) and National Bank of Canada (CSV). [Add yours](docs/development.md#add-a-bank).
- **Accounts:** checking, credit card, savings and investment, in several currencies.
- **Languages:** English and French, categories included.
- **Exports:** CSV, or Elasticsearch to build your own dashboards.

## Quick start

With [Docker](https://docs.docker.com/get-docker/):

```bash
git clone https://github.com/Ovski4/expenses-categorizer.git
cd expenses-categorizer
docker compose run --rm php composer install

# create the tables, to run again after each update
docker compose run --rm php php bin/console doctrine:migrations:migrate --no-interaction

# load the demo data: two years of invented transactions
docker compose run --rm php php bin/console doctrine:fixtures:load --group=demo --append

docker compose up -d

# allow the app to store the uploaded statements
docker compose exec account_statement_parser chown -R 1000 /var/statements
```

Open [http://localhost](http://localhost).

To start with your own data, leave out `--group=demo`: only a set of categories is loaded.

This setup is meant for trying the app and developing. The app has no login: do not expose it to the internet without protection.

## Contributing

Tests, linters and new banks: see the [development guide](docs/development.md).
