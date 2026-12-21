<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatLog extends Model
{
    protected $fillable = ['question', 'answer', 'sources', 'status'];

    protected $casts = ['sources' => 'array'];
}
