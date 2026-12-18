<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A page's field values on the live website, as the connector last sent them. */
class WordpressPageValue extends Model
{
    protected $fillable = ['site_id', 'path_hash', 'path', 'post_id', 'post_type', 'fields', 'modified_at'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'modified_at' => 'datetime'];
    }

    public static function hashOf(string $path): string
    {
        return hash('sha256', $path);
    }
}
