<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Upload extends Model
{
    protected $fillable = [
        'filename',
        'original_filename',
        'file_path',
        'file_hash',
        'status',
        'total_rows',
        'processed_rows',
        'error_message',
    ];
}
