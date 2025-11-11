<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductImportRun extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'started_at',
        'finished_at',
        'last_page',
        'last_cursor',
        'total_imported',
        'total_failed',
        'status',
        'options',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'last_page' => 'integer',
        'total_imported' => 'integer',
        'total_failed' => 'integer',
        'options' => 'array',
    ];

    /**
     * Get the errors for this import run.
     */
    public function errors(): HasMany
    {
        return $this->hasMany(ProductImportError::class, 'run_id');
    }

    /**
     * Find the last incomplete run.
     *
     * @return self|null
     */
    public static function findLastIncomplete(): ?self
    {
        return static::where('status', 'running')
            ->orWhere('status', 'failed')
            ->latest('started_at')
            ->first();
    }

    /**
     * Mark this run as completed.
     *
     * @return void
     */
    public function markCompleted(): void
    {
        $this->update([
            'status' => 'completed',
            'finished_at' => now(),
        ]);
    }

    /**
     * Mark this run as failed.
     *
     * @return void
     */
    public function markFailed(): void
    {
        $this->update([
            'status' => 'failed',
            'finished_at' => now(),
        ]);
    }

    /**
     * Update progress checkpoint (crash-safe).
     *
     * @param int $page
     * @param int $imported
     * @param int $failed
     * @return void
     */
    public function updateCheckpoint(int $page, int $imported, int $failed): void
    {
        $this->update([
            'last_page' => $page,
            'total_imported' => $imported,
            'total_failed' => $failed,
        ]);
    }
}
