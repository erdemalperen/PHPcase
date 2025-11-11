<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductImportError extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'sku',
        'external_id',
        'errors',
        'payload',
        'occurred_at',
        'run_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'errors' => 'array',
        'payload' => 'array',
        'occurred_at' => 'datetime',
    ];

    /**
     * Get the import run that owns this error.
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ProductImportRun::class, 'run_id');
    }
}
