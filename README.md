# Shabakah (الشبكة) — Laravel Package

Graph-powered scholarly discovery: projects, saved queries, papers, citation networks, analytics, and LLM-assisted labels.

## Install (local path)
```json
// in your app composer.json
"repositories": [
  { "type": "path", "url": "../shabakah-package" }
]
```
```bash
composer require nexus-scholar/shabakah:dev-main
php artisan vendor:publish --provider="Shabakah\Laravel\ShabakahServiceProvider" --tag=config --tag=migrations
php artisan migrate
```

## .env
```
OPENALEX_MAILTO=you@domain.tld
SEMANTIC_SCHOLAR_API_KEY=sk-...
CROSSREF_MAILTO=you@domain.tld
SHABAKAH_LLM_DRIVER=null
```

## Usage
```php
$saved = \Shabakah\Laravel\Facades\Shabakah::search()->runAndStore($projectId, 'Search Q', ['q'=>'vision transformers']);
$snapshot = \Shabakah\Laravel\Facades\Shabakah::graph()->buildSnapshot($project);
\Shabakah\Laravel\Facades\Shabakah::labeling()->labelClusters($snapshot, 'ar');
```
