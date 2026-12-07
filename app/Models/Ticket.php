<?php

namespace App\Models;

use App\Enums\Priority;
use App\Enums\SlaState;
use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ticket extends Model
{
    /** @use HasFactory<\Database\Factories\TicketFactory> */
    use HasFactory;

    protected $fillable = [
        'subject', 'body', 'requester_name', 'requester_email', 'status', 'priority',
        'assignee_id', 'first_response_minutes', 'resolution_minutes',
        'first_response_due_at', 'resolution_due_at', 'first_responded_at', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => Priority::class,
            'first_response_due_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'first_response_minutes' => 'integer',
            'resolution_minutes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // The reference is the customer's handle on the ticket, so it is
        // derived from the row id: unique, stable and short enough to read out.
        static::created(function (Ticket $ticket) {
            $ticket->forceFill(['reference' => 'HD-'.(1000 + $ticket->id)])->saveQuietly();
        });
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Reply::class)->orderBy('created_at')->orderBy('id');
    }

    public function pauses(): HasMany
    {
        return $this->hasMany(TicketPause::class)->orderBy('paused_at');
    }

    public function openPause(): HasOne
    {
        return $this->hasOne(TicketPause::class)->whereNull('resumed_at')->latestOfMany();
    }

    public function isPaused(): bool
    {
        return $this->relationLoaded('openPause')
            ? $this->openPause !== null
            : $this->openPause()->exists();
    }

    public function isResolved(): bool
    {
        return in_array($this->status, [TicketStatus::Resolved, TicketStatus::Closed], true);
    }

    /** The deadline the clock is currently counting down to. */
    public function activeDueAt(): \Illuminate\Support\Carbon
    {
        return $this->first_responded_at === null
            ? $this->first_response_due_at
            : $this->resolution_due_at;
    }

    public function activeWindowMinutes(): int
    {
        return $this->first_responded_at === null
            ? $this->first_response_minutes
            : $this->resolution_minutes;
    }

    public function slaState(): SlaState
    {
        return app(\App\Services\SlaClock::class)->state($this);
    }

    /** @param  Builder<Ticket>  $query */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn (TicketStatus $s) => $s->value, TicketStatus::open()));
    }
}
