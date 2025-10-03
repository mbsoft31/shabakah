# Repository Guidelines

## Project Structure & Module Organization
The package targets Laravel 12+ and ships as PSR-4 autoloaded under `Shabakah\\`. Domain logic sits in `src/Domain` (models, DTOs, contracts) with `src/Application/Services` orchestrating use cases. Infrastructure adapters (OpenAlex, Semantic Scholar, graph builders, LLM) live in `src/Infrastructure`. Laravel integration points—including the service provider, facades, and artisan commands—are under `src/Laravel`. Default config is in `src/Config/shabakah.php`; publish it into a host app with the `config` tag. Database migrations that seed the host application tables are in `database/migrations`.

## Build, Test, and Development Commands
Run `composer install` to pull dependencies and generate the PSR-4 autoloader. Use `composer dump-autoload` after introducing new classes so test apps resolve them immediately. Inside a host Laravel app, run `php artisan vendor:publish --provider="Shabakah\\Laravel\\ShabakahServiceProvider" --tag=config --tag=migrations` then `php artisan migrate` to create tables. Package console utilities—like `php artisan shabakah:build-graph --project=123` and `php artisan shabakah:label-clusters --project=123`—exercise the main flows during dev.

## Coding Style & Naming Conventions
Write PHP 8.2 code following PSR-12: four-space indentation, lowercase keywords, and braces on new lines. Match the existing naming scheme: classes and DTOs in PascalCase (`GraphService`), interfaces suffixed with their responsibility (`GraphBuilder`, `ScholarlyGateway`), and Eloquent models mirroring table names. Keep constructor promotion and typed properties consistent. When contributing new adapters, mirror the folder layout under `src/Infrastructure/<Domain>`.

## Testing Guidelines
A formal `tests/` suite has not been added yet; prefer Pest or PHPUnit with PSR-4 namespaces under `tests/` to match the autoload-dev mapping. Name files after the unit under test (`SearchServiceTest.php`) and group scenarios by feature (`tests/Application`). Until continuous integration is wired up, run `vendor/bin/pest` (or `vendor/bin/phpunit` once installed) locally before proposing a change, and document any gaps in the PR.

## Commit & Pull Request Guidelines
Use imperative, scoped commit messages (e.g., `graph: add weighted cluster summaries`) and keep related changes squashed. For pull requests, include: a concise summary of intent, linked issue or context, testing notes (commands + results), and screenshots or JSON samples whenever the change affects exported data structures. Flag breaking schema or config changes prominently and update README + config stubs when behavior shifts.

## Security & Configuration Tips
Never commit API keys; rely on `.env` placeholders (`OPENALEX_MAILTO`, `SEMANTIC_SCHOLAR_API_KEY`, `CROSSREF_MAILTO`, `SHABAKAH_LLM_DRIVER`). Validate third-party responses before persistence, and guard outbound LLM calls via the `LlmManager` abstraction so fallback drivers remain deterministic.
