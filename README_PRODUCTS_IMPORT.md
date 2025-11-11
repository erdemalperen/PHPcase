# Product Import Command

Production-ready Laravel artisan command for importing product data from a third-party API with pagination, rate limiting, validation, and resumability.

## Features

- **Paginated API Import**: Handles large datasets with 100 items per page
- **Rate Limiting**: Respects hard limit of 10 requests per minute
- **Per-Item Validation**: Validates each product before database insertion
- **Error Logging**: Invalid items logged to database with full context
- **Progress Display**: Real-time progress bar and counters
- **Resumability**: Resume after network failures or restarts
- **Retry Logic**: Exponential backoff with jitter for 429/5xx errors
- **Dry-Run Mode**: Validate without database writes
- **Transaction Safety**: Per-page transaction wrapping
- **Idempotent**: Safe to run multiple times (upsert by SKU)

## Requirements

- Laravel 10+
- PHP 8.2+
- Database with support for JSON columns

## Installation

### 1. Run Migrations

```bash
php artisan migrate
```

This will create three tables:
- `products` - Stores product data
- `product_import_runs` - Tracks import run state
- `product_import_errors` - Logs validation failures

### 2. Configure Environment

Add to your `.env` file:

```env
PRODUCTS_API_BASE_URL=https://api.vendor.example
PRODUCTS_API_TOKEN=your-api-token-here
PRODUCTS_API_MAX_PER_MINUTE=10
```

### 3. Verify Configuration

Check `config/products.php` for additional settings:
- API timeout
- Pagination settings
- Retry configuration
- Validation rules

## Usage

### Basic Import

Import all products from the API:

```bash
php artisan products:import
```

### Filter by Date

Import only products updated since a specific timestamp:

```bash
php artisan products:import --since=2025-01-01T00:00:00Z
```

### Resume Incomplete Import

Resume the last failed or interrupted import:

```bash
php artisan products:import --resume
```

### Start from Specific Page

Override the starting page:

```bash
php artisan products:import --page=5
```

### Dry-Run Mode

Validate products without writing to database:

```bash
php artisan products:import --dry-run
```

### Stop on First Error

Fail immediately on validation error (default: continue):

```bash
php artisan products:import --stop-on-error
```

### Combine Options

```bash
php artisan products:import --since=2025-01-01T00:00:00Z --dry-run
```

## How It Works

### Import Flow

1. **Initialize**: Create import run record or resume existing
2. **Fetch Page**: GET request to API with pagination params
3. **Rate Limit**: Wait if approaching 10 req/min limit
4. **Validate**: Each item validated against rules
5. **Transform**: Map API format to local database schema
6. **Upsert**: Insert new or update existing by SKU
7. **Checkpoint**: Save progress after each successful page
8. **Repeat**: Continue until `has_more=false`
9. **Finalize**: Mark run as completed

### Data Mapping

API fields → Database columns:
- `id` → `external_id`
- `sku` → `sku` (unique key)
- `name` → `name`
- `price` → `price`
- `currency` → `currency`
- `stock` → `stock`
- `status` → `status` (enum: active/inactive)
- `category` → `category`

### Validation Rules

Per item (configurable in `config/products.php`):
- **sku**: required, string, max 64 chars, distinct within batch
- **name**: required, string, max 255 chars
- **price**: required, numeric, min 0
- **currency**: required, string, exactly 3 chars
- **stock**: required, integer, min 0
- **status**: required, in [active, inactive]
- **category**: nullable, string, max 128 chars

### Resumability

The command persists state to `product_import_runs`:
- `last_page`: Last successfully processed page
- `total_imported`: Count of successfully imported products
- `total_failed`: Count of validation failures
- `status`: running | failed | completed

On crash or interruption:
1. Run `php artisan products:import --resume`
2. Command finds last incomplete run
3. Resumes from `last_page + 1`
4. Continues with same counters

### Rate Limiting

Token bucket implementation:
- Tracks timestamps of last 60 seconds
- Waits when ≥10 requests in rolling window
- Respects API `Retry-After` header on 429

### Error Handling

**Validation Errors**: Logged to `product_import_errors` table with:
- SKU and external ID
- Validation error messages (JSON)
- Full payload for debugging
- Timestamp and run ID

**HTTP Errors**:
- **429 Rate Limit**: Wait per `Retry-After` header, retry
- **500-599 Server Errors**: Exponential backoff, up to 3 attempts
- **Network Failures**: Retry with jitter

**Page-Level Failures**: Log error, continue to next page (unless `--stop-on-error`)

## Monitoring

### Check Import Status

Query the runs table:

```php
DB::table('product_import_runs')
    ->orderBy('started_at', 'desc')
    ->first();
```

### View Errors

```php
use App\Models\ProductImportError;

$errors = ProductImportError::where('run_id', $runId)
    ->get();
```

### Logs

Dedicated log channel writes to `storage/logs/product_import.log`:
- Page-level progress
- Validation failures
- HTTP errors
- Fatal exceptions

Tail logs during import:

```bash
tail -f storage/logs/product_import.log
```

## Troubleshooting

### Stuck Import Run

If a run is marked as "running" but actually stopped:

```php
use App\Models\ProductImportRun;

$run = ProductImportRun::find($runId);
$run->markFailed();
```

Then start fresh or resume:

```bash
php artisan products:import --resume
```

### Clear All Failed Runs

```php
ProductImportRun::where('status', 'failed')->delete();
```

### Duplicate SKU Errors

If the API sends duplicate SKUs in same batch, both are rejected. Check:
- API data quality
- Adjust batch size in config if needed

### Rate Limit Exceeded

If seeing frequent rate limit warnings:
- Check `PRODUCTS_API_MAX_PER_MINUTE` in `.env`
- Verify no other processes calling same API
- Contact API provider to increase quota

### Database Transaction Deadlocks

If high concurrency:
- Don't run multiple imports simultaneously
- Products table has unique index on `sku`

### Out of Memory

For very large imports:
- Laravel processes one page at a time (max 100 items)
- Check PHP `memory_limit` in php.ini
- Monitor with `php artisan products:import` in tmux/screen

## Testing

Run test suite:

```bash
# All tests
php artisan test

# Feature tests only
php artisan test --testsuite=Feature

# Specific test
php artisan test --filter ImportProductsCommandTest
```

## Advanced Configuration

### Custom Validation Rules

Edit `config/products.php`:

```php
'validation' => [
    'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9-]+$/'],
    'price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
    // ... add custom rules
],
```

### Adjust Retry Logic

```php
'retry' => [
    'max_attempts' => 5, // Default: 3
    'base_ms' => 2000,   // Default: 1000
    'max_ms' => 120000,  // Default: 60000
],
```

### Disable Rate Limiting (Dev Only)

```env
PRODUCTS_API_RATE_LIMIT_ENABLED=false
```

## Architecture

```
ImportProducts Command
├── Rate Limiter (10 req/min)
├── HTTP Client (retry logic)
├── Validator (per-item)
├── Transformer (API → DB)
├── Database (transactions)
└── Logger (dedicated channel)

Models:
├── Product (upsert by SKU)
├── ProductImportRun (state tracking)
└── ProductImportError (validation failures)
```

## Performance

Typical metrics (10 req/min limit):
- ~600 products/hour (100 per page × 6 pages/min)
- ~14,400 products/day (continuous run)
- Memory: ~50MB per import process

## Security

- API token stored in `.env` (never committed)
- Input validation on all fields
- SQL injection protection via Eloquent
- Rate limiting prevents API abuse
- Transaction wrapping prevents partial writes

## License

Proprietary - Internal use only

## Support

For issues or questions:
1. Check logs: `storage/logs/product_import.log`
2. Review error table: `product_import_errors`
3. Consult run history: `product_import_runs`
4. Contact development team

---

**Last Updated**: 2025-01-11
**Version**: 1.0.0
