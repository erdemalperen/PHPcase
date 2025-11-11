<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductImportError;
use App\Models\ProductImportRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Console\Helper\ProgressBar;

class ImportProducts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'products:import
                            {--since= : Filter products updated since this ISO8601 timestamp}
                            {--page= : Start from a specific page number}
                            {--resume : Resume the last incomplete import run}
                            {--dry-run : Validate and report without database writes}
                            {--stop-on-error : Stop immediately on first validation error}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import products from third-party API with pagination, rate limiting, and resumability';

    /**
     * Import run instance.
     */
    protected ?ProductImportRun $run = null;

    /**
     * Counters for tracking progress.
     */
    protected int $totalImported = 0;
    protected int $totalUpdated = 0;
    protected int $totalFailed = 0;
    protected int $totalSkipped = 0;

    /**
     * Rate limiting: track request timestamps.
     */
    protected array $requestTimestamps = [];

    /**
     * Configuration cache.
     */
    protected array $config = [];

    /**
     * Progress bar instance.
     */
    protected ?ProgressBar $progressBar = null;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        try {
            $this->loadConfig();
            $this->displayHeader();

            // Handle resume option
            if ($this->option('resume')) {
                return $this->handleResume();
            }

            // Start new import run
            return $this->startNewImport();

        } catch (\Throwable $e) {
            $this->handleFatalError($e);
            return Command::FAILURE;
        }
    }

    /**
     * Load configuration into cache.
     */
    protected function loadConfig(): void
    {
        $this->config = [
            'api_base_url' => config('products.api.base_url'),
            'api_token' => config('products.api.token'),
            'api_timeout' => config('products.api.timeout', 30),
            'per_page' => config('products.pagination.per_page', 100),
            'max_per_minute' => config('products.rate_limit.max_per_minute', 10),
            'rate_limit_enabled' => config('products.rate_limit.enabled', true),
            'retry_max_attempts' => config('products.retry.max_attempts', 3),
            'retry_base_ms' => config('products.retry.base_ms', 1000),
            'retry_max_ms' => config('products.retry.max_ms', 60000),
            'validation_rules' => config('products.validation', []),
        ];

        // Validate required config
        if (empty($this->config['api_base_url']) || empty($this->config['api_token'])) {
            throw new \RuntimeException('API base URL and token must be configured.');
        }
    }

    /**
     * Display command header with configuration.
     */
    protected function displayHeader(): void
    {
        $this->info('╔════════════════════════════════════════════════════════╗');
        $this->info('║           Product Import Command                      ║');
        $this->info('╚════════════════════════════════════════════════════════╝');
        $this->line('');
        $this->line('Configuration:');
        $this->line("  API URL:          {$this->config['api_base_url']}");
        $this->line("  Rate Limit:       {$this->config['max_per_minute']} req/min");
        $this->line("  Per Page:         {$this->config['per_page']}");
        $this->line("  Dry Run:          " . ($this->option('dry-run') ? 'Yes' : 'No'));
        $this->line("  Stop on Error:    " . ($this->option('stop-on-error') ? 'Yes' : 'No'));
        $this->line('');
    }

    /**
     * Handle resume from last incomplete run.
     */
    protected function handleResume(): int
    {
        $this->run = ProductImportRun::findLastIncomplete();

        if (!$this->run) {
            $this->error('No incomplete import run found to resume.');
            return Command::FAILURE;
        }

        $this->info("Resuming import run #{$this->run->id} from page {$this->run->last_page}");
        $this->totalImported = $this->run->total_imported;
        $this->totalFailed = $this->run->total_failed;

        // Resume from last successful page + 1
        $startPage = $this->run->last_page + 1;
        $since = $this->run->options['since'] ?? null;

        return $this->runImport($startPage, $since);
    }

    /**
     * Start a new import process.
     */
    protected function startNewImport(): int
    {
        $startPage = (int) ($this->option('page') ?? 1);
        $since = $this->option('since');

        if (!$this->option('dry-run')) {
            $this->run = ProductImportRun::create([
                'started_at' => now(),
                'status' => 'running',
                'last_page' => 0,
                'options' => [
                    'since' => $since,
                    'start_page' => $startPage,
                ],
            ]);

            $this->info("Started import run #{$this->run->id}");
        } else {
            $this->warn('DRY RUN MODE - No database changes will be made');
        }

        return $this->runImport($startPage, $since);
    }

    /**
     * Run the import process with pagination.
     */
    protected function runImport(int $startPage, ?string $since): int
    {
        $currentPage = $startPage;
        $hasMore = true;

        $this->info('Starting import...');
        $this->line('');

        while ($hasMore) {
            $this->info("Processing page {$currentPage}...");

            try {
                // Apply rate limiting
                $this->applyRateLimit();

                // Fetch page data
                $response = $this->fetchPage($currentPage, $since);

                // Process the page
                $result = $this->processPage($response['data'], $currentPage);

                // Update checkpoint
                if (!$this->option('dry-run')) {
                    $this->run->updateCheckpoint(
                        $currentPage,
                        $this->totalImported,
                        $this->totalFailed
                    );
                }

                // Check if there are more pages
                $hasMore = $response['has_more'] ?? false;

                if (!$hasMore && empty($response['data'])) {
                    break;
                }

                // Display progress
                $this->displayProgress($currentPage, $response['total'] ?? 0);

                $currentPage++;

            } catch (\Exception $e) {
                $this->logError("Page {$currentPage} failed: {$e->getMessage()}", [
                    'page' => $currentPage,
                    'exception' => $e->getMessage(),
                ]);

                if ($this->option('stop-on-error')) {
                    throw $e;
                }

                // Continue to next page on error unless stop-on-error is set
                $currentPage++;
            }
        }

        return $this->finishImport();
    }

    /**
     * Fetch a page of products from the API with retry logic.
     */
    protected function fetchPage(int $page, ?string $since): array
    {
        $attempt = 0;
        $maxAttempts = $this->config['retry_max_attempts'];

        while ($attempt < $maxAttempts) {
            try {
                $url = "{$this->config['api_base_url']}/products";
                $query = [
                    'page' => $page,
                    'per_page' => $this->config['per_page'],
                ];

                if ($since) {
                    $query['since'] = $since;
                }

                $response = Http::timeout($this->config['api_timeout'])
                    ->withToken($this->config['api_token'])
                    ->get($url, $query);

                // Handle rate limiting from API
                if ($response->status() === 429) {
                    $retryAfter = $response->header('Retry-After') ?? $this->calculateBackoff($attempt);
                    $this->warn("Rate limited by API. Waiting {$retryAfter} seconds...");
                    sleep((int) $retryAfter);
                    $attempt++;
                    continue;
                }

                // Handle server errors with exponential backoff
                if ($response->status() >= 500) {
                    $backoff = $this->calculateBackoff($attempt);
                    $this->warn("Server error (HTTP {$response->status()}). Retrying in {$backoff}s... (Attempt " . ($attempt + 1) . "/{$maxAttempts})");
                    sleep($backoff);
                    $attempt++;
                    continue;
                }

                $response->throw();

                // Record request timestamp for rate limiting
                $this->requestTimestamps[] = microtime(true);

                return $response->json();

            } catch (\Illuminate\Http\Client\RequestException $e) {
                if ($attempt >= $maxAttempts - 1) {
                    throw new \RuntimeException("Failed to fetch page {$page} after {$maxAttempts} attempts: " . $e->getMessage());
                }
                $attempt++;
            }
        }

        throw new \RuntimeException("Failed to fetch page {$page}");
    }

    /**
     * Calculate exponential backoff with jitter.
     */
    protected function calculateBackoff(int $attempt): int
    {
        $backoffMs = min(
            $this->config['retry_base_ms'] * pow(2, $attempt),
            $this->config['retry_max_ms']
        );

        // Add jitter (±20%)
        $jitter = $backoffMs * 0.2 * (mt_rand(-100, 100) / 100);
        $backoffMs += $jitter;

        return (int) max(1, $backoffMs / 1000);
    }

    /**
     * Apply rate limiting to respect max requests per minute.
     */
    protected function applyRateLimit(): void
    {
        if (!$this->config['rate_limit_enabled']) {
            return;
        }

        $now = microtime(true);
        $oneMinuteAgo = $now - 60;

        // Remove timestamps older than 1 minute
        $this->requestTimestamps = array_filter(
            $this->requestTimestamps,
            fn($ts) => $ts > $oneMinuteAgo
        );

        $requestsInLastMinute = count($this->requestTimestamps);

        if ($requestsInLastMinute >= $this->config['max_per_minute']) {
            // Calculate wait time until the oldest request is > 1 minute old
            $oldestRequest = min($this->requestTimestamps);
            $waitSeconds = ceil(60 - ($now - $oldestRequest));

            if ($waitSeconds > 0) {
                $this->warn("Rate limit: waiting {$waitSeconds}s (current: {$requestsInLastMinute}/{$this->config['max_per_minute']} req/min)");
                sleep((int) $waitSeconds);
            }
        }
    }

    /**
     * Process a page of products.
     */
    protected function processPage(array $items, int $pageNumber): array
    {
        $pageImported = 0;
        $pageUpdated = 0;
        $pageFailed = 0;
        $pageSkipped = 0;

        // Check for duplicate SKUs within the batch
        $skus = array_column($items, 'sku');
        $duplicateSkus = array_diff_assoc($skus, array_unique($skus));

        foreach ($items as $item) {
            try {
                // Transform API data to local format
                $productData = $this->transformProduct($item);

                // Validate product data
                $validator = Validator::make($productData, $this->config['validation_rules']);

                // Add distinct validation for SKU within batch
                if (in_array($productData['sku'] ?? null, $duplicateSkus)) {
                    $validator->after(function ($validator) {
                        $validator->errors()->add('sku', 'The sku must be distinct within the batch.');
                    });
                }

                if ($validator->fails()) {
                    $this->handleValidationError($item, $validator->errors()->toArray());
                    $pageFailed++;
                    $this->totalFailed++;

                    if ($this->option('stop-on-error')) {
                        throw new \RuntimeException("Validation failed for SKU: {$productData['sku']}");
                    }

                    continue;
                }

                // Check if product already exists
                $exists = Product::where('sku', $productData['sku'])->exists();

                // Skip database write in dry-run mode
                if ($this->option('dry-run')) {
                    $this->line("  [DRY-RUN] Would " . ($exists ? 'update' : 'create') . " product: {$productData['sku']}");
                    $pageImported++;
                    continue;
                }

                // Upsert product with transaction
                DB::transaction(function () use ($productData, $exists, &$pageImported, &$pageUpdated) {
                    Product::updateOrCreate(
                        ['sku' => $productData['sku']],
                        $productData
                    );

                    if ($exists) {
                        $pageUpdated++;
                        $this->totalUpdated++;
                    } else {
                        $pageImported++;
                        $this->totalImported++;
                    }
                });

            } catch (\Exception $e) {
                $this->handleProcessingError($item, $e->getMessage());
                $pageFailed++;
                $this->totalFailed++;

                if ($this->option('stop-on-error')) {
                    throw $e;
                }
            }
        }

        return compact('pageImported', 'pageUpdated', 'pageFailed', 'pageSkipped');
    }

    /**
     * Transform API product data to local format.
     */
    protected function transformProduct(array $apiProduct): array
    {
        return [
            'external_id' => $apiProduct['id'] ?? null,
            'sku' => $apiProduct['sku'] ?? null,
            'name' => $apiProduct['name'] ?? null,
            'price' => $apiProduct['price'] ?? null,
            'currency' => $apiProduct['currency'] ?? null,
            'stock' => $apiProduct['stock'] ?? 0,
            'status' => $apiProduct['status'] ?? 'active',
            'category' => $apiProduct['category'] ?? null,
        ];
    }

    /**
     * Handle validation error for a product.
     */
    protected function handleValidationError(array $item, array $errors): void
    {
        $sku = $item['sku'] ?? 'unknown';
        $externalId = $item['id'] ?? null;

        $this->warn("  Validation failed for SKU: {$sku}");

        $this->logError("Product validation failed", [
            'sku' => $sku,
            'external_id' => $externalId,
            'errors' => $errors,
            'payload' => $item,
        ]);

        if (!$this->option('dry-run') && $this->run) {
            ProductImportError::create([
                'sku' => $sku,
                'external_id' => $externalId,
                'errors' => $errors,
                'payload' => $item,
                'occurred_at' => now(),
                'run_id' => $this->run->id,
            ]);
        }
    }

    /**
     * Handle processing error for a product.
     */
    protected function handleProcessingError(array $item, string $errorMessage): void
    {
        $sku = $item['sku'] ?? 'unknown';

        $this->logError("Product processing failed", [
            'sku' => $sku,
            'error' => $errorMessage,
            'payload' => $item,
        ]);

        if (!$this->option('dry-run') && $this->run) {
            ProductImportError::create([
                'sku' => $sku,
                'external_id' => $item['id'] ?? null,
                'errors' => ['processing' => [$errorMessage]],
                'payload' => $item,
                'occurred_at' => now(),
                'run_id' => $this->run->id,
            ]);
        }
    }

    /**
     * Display progress information.
     */
    protected function displayProgress(int $currentPage, int $total): void
    {
        $this->line('');
        $this->info("Page {$currentPage} completed:");
        $this->line("  Imported:  {$this->totalImported}");
        $this->line("  Updated:   {$this->totalUpdated}");
        $this->line("  Failed:    {$this->totalFailed}");
        $this->line("  Total:     {$total}");
        $this->line('');
    }

    /**
     * Finish the import process.
     */
    protected function finishImport(): int
    {
        $this->line('');
        $this->info('Import completed!');
        $this->line('');
        $this->line('Summary:');
        $this->line("  Total Imported: {$this->totalImported}");
        $this->line("  Total Updated:  {$this->totalUpdated}");
        $this->line("  Total Failed:   {$this->totalFailed}");
        $this->line('');

        if (!$this->option('dry-run') && $this->run) {
            $this->run->markCompleted();
            $this->info("Import run #{$this->run->id} marked as completed.");
        }

        $this->logInfo('Import completed successfully', [
            'imported' => $this->totalImported,
            'updated' => $this->totalUpdated,
            'failed' => $this->totalFailed,
        ]);

        return $this->totalFailed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Handle fatal errors.
     */
    protected function handleFatalError(\Throwable $e): void
    {
        $this->error('Fatal error occurred:');
        $this->error($e->getMessage());

        $this->logError('Fatal import error', [
            'exception' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ]);

        if (!$this->option('dry-run') && $this->run) {
            $this->run->markFailed();
            $this->warn("Import run #{$this->run->id} marked as failed.");
        }
    }

    /**
     * Log informational message.
     */
    protected function logInfo(string $message, array $context = []): void
    {
        Log::channel('product_import')->info($message, $context);
    }

    /**
     * Log error message.
     */
    protected function logError(string $message, array $context = []): void
    {
        Log::channel('product_import')->error($message, $context);
    }
}
