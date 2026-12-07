<?php

namespace App\Models;

use App\Enums\Priority;
use Illuminate\Database\Eloquent\Model;

class SlaPolicy extends Model
{
    protected $fillable = ['priority', 'first_response_minutes', 'resolution_minutes'];

    protected function casts(): array
    {
        return [
            'priority' => Priority::class,
            'first_response_minutes' => 'integer',
            'resolution_minutes' => 'integer',
        ];
    }

    public static function for(Priority $priority): self
    {
        return self::where('priority', $priority->value)->firstOrFail();
    }
}
