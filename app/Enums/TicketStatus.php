<?php

namespace App\Enums;

enum TicketStatus: string
{
    case Open = 'open';
    case PendingCustomer = 'pending_customer';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::PendingCustomer => 'Waiting on customer',
            self::Resolved => 'Resolved',
            self::Closed => 'Closed',
        };
    }

    /** Statuses where the SLA clock is still running (unless a pause says otherwise). */
    public function isLive(): bool
    {
        return in_array($this, [self::Open, self::PendingCustomer], true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Open, self::PendingCustomer];
    }
}
