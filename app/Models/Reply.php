<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reply extends Model
{
    public const AGENT = 'agent';
    public const CUSTOMER = 'customer';

    protected $fillable = ['ticket_id', 'author_type', 'user_id', 'author_name', 'body', 'canned_reply_id'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cannedReply(): BelongsTo
    {
        return $this->belongsTo(CannedReply::class);
    }

    public function isFromAgent(): bool
    {
        return $this->author_type === self::AGENT;
    }
}
