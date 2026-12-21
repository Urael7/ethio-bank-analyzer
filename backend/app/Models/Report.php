<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Report extends Model
{
    protected $fillable = ['bank_id', 'fiscal_year', 'period_start', 'period_end', 'currency', 'file_name', 'source_url', 'page_count'];

    protected $casts = ['period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d'];

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }

    /** Link to the PDF served by this API, opened at the given page. */
    public function pdfUrl(?int $page = null): string
    {
        return url("/api/reports/{$this->id}/pdf").($page ? "#page={$page}" : '');
    }
}
