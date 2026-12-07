<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketPause extends Model
{
    public const WAITING_ON_CUSTOMER = 'waiting_on_customer';
    public const WAITING_ON_THIRD_PARTY = 'waiting_on_third_party';
    public const INTERNAL_REVIEW = 'internal_review';

    /** @var array<string, string> */
    public const REASONS = [
        self::WAITING_ON_CUSTOMER => 'Waiting on the customer',
        self::WAITING_ON_THIRD_PARTY => 'Waiting on a third party',
        self::INTERNAL_REVIEW => 'Internal review',
    ];

    protected $fillable = ['ticket_id', 'reason', 'paused_at', 'resumed_at', 'resumed_by'];

    protected function casts(): array
    {
        return [
            'paused_at' => 'datetime',
            'resumed_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function minutes(): int
    {
        return (int) round($this->paused_at->diffInSeconds($this->resumed_at ?? now()) / 60);
    }

    public function label(): string
    {
        return self::REASONS[$this->reason] ?? ucfirst(str_replace('_', ' ', $this->reason));
    }

    /** Only "waiting on the customer" changes what the ticket looks like to the team. */
    public function isCustomerWait(): bool
    {
        return $this->reason === self::WAITING_ON_CUSTOMER;
    }
}
