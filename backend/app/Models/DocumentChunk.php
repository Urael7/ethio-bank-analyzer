<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChunk extends Model
{
    protected $fillable = ['report_id', 'page', 'chunk_index', 'content', 'embedding'];

    protected $hidden = ['embedding'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }
}
