# Beacon Desk

A support desk for a small team, built around the part most helpdesks get wrong: the SLA clock.
It runs while someone is working the ticket, stops when the ticket is waiting on somebody else, and
starts again where it left off. Built with Laravel 13.

![The ticket queue](docs/screenshots/01-tickets.png)

## What it does

- **The clock stops when the work stops.** A ticket can be paused with a reason: waiting on the
  customer, waiting on a third party, or in internal review. While it is paused nothing counts
  against the team, so a customer who takes three days to answer does not burn the agent's SLA.
- **Resuming moves the deadline, it does not recompute it.** Both deadlines are pushed forward by
  exactly the paused minutes, and the pause is kept as a row with who resumed it and when. Two
  pauses of 30 and 45 minutes add up to 75.
- **Two clocks per ticket.** First response and resolution, both snapshotted from the policy for
  the ticket's priority when it opens. Editing a policy afterwards does not move a deadline on a
  ticket that is already running.
- **Four states you can sort a queue by.** On track, at risk (inside the last quarter of the
  window), breached, and paused. A paused ticket is never shown as breached, because the clock is
  not running.
- **A customer page with no login.** Each ticket has a short reference, and `/t/HD-1006` is the
  customer's view of it: their message, the agent's replies, and a reply box. A customer reply is
  the event that resumes a paused clock.
- **Canned replies with placeholders.** `{{requester_name}}`, `{{agent_name}}`,
  `{{ticket_reference}}` and `{{ticket_subject}}` are filled in when an agent picks the reply, and
  the reply's use count goes up. Unknown placeholders are left visible rather than blanked.
- **Workload by agent.** Open, at risk, breached and paused counts per agent, their oldest ticket
  and the deadline coming next.

| Ticket with a paused clock | Workload | Canned replies | Customer view |
| --- | --- | --- | --- |
| ![Ticket](docs/screenshots/02-ticket-sla.png) | ![Workload](docs/screenshots/03-workload.png) | ![Canned](docs/screenshots/04-canned-replies.png) | ![Portal](docs/screenshots/05-customer-view.png) |

## Stack

| Layer | Choice |
| --- | --- |
| Framework | Laravel 13 (PHP 8.3+) |
| Database | SQLite by default, MySQL or Postgres by changing `.env` |
| Views | Blade, one stylesheet in `public/css/app.css`, ~30 lines of vanilla JS for the canned reply picker |
| Auth | Session guard for agents, no login for the customer page |
| Tests | PHPUnit 12, 36 tests |

## Requirements

- PHP 8.3 or newer with `pdo_sqlite`, `mbstring`, `dom`, `fileinfo`
- Composer 2

## Run it locally

```bash
git clone <this-repo> beacon-desk && cd beacon-desk
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Then open http://127.0.0.1:8000 and sign in:

```
email:    mariam@beacondesk.example
password: password
```

The seeder writes three agents, four SLA policies, six canned replies and sixteen tickets spread
across every clock state: on track, at risk, breached, paused for the customer, paused for a third
party, resolved inside the window and resolved late. Every company, person and email is invented
and every address is on `example.com`.

The customer page needs no login. From the ticket page, the "Customer view" button opens it.

## How the clock works

`app/Services/SlaClock.php` is the whole idea in about a hundred lines.

- **Deadlines live on the ticket.** `first_response_due_at` and `resolution_due_at` are columns, so
  the queue can be sorted by the deadline that matters without computing anything per row.
- **A pause is a row, not a flag.** `ticket_pauses` holds `paused_at`, `resumed_at` and who resumed.
  "Is this paused" is "does an open pause row exist", which also gives the history for free.
- **Resuming shifts both deadlines** by the paused duration, including a deadline that passed while
  the ticket was paused: the clock owed the customer that time either way.
- **The first reply stops the first clock.** Once `first_responded_at` is stamped, the state is
  measured against the resolution deadline instead. A ticket that missed its first response but is
  comfortably inside its resolution window reads as on track, which is what an agent needs to see.
- **Resolved tickets are judged, not counted down.** `resolved_at` against `resolution_due_at` gives
  met or missed, so the queue can show what actually happened.

## Tests

```bash
php artisan test
```

36 tests, 106 assertions, in-memory SQLite.

| File | Covers |
| --- | --- |
| `SlaClockTest` | Policy snapshot at start, on track / at risk / breached thresholds, the clock freezing while paused, one and two pauses shifting both deadlines, a deadline that passed while paused, the first response handing over to the resolution clock, met and missed resolutions, and the three refusals (pause twice, pause a resolved ticket, resume an unpaused one) |
| `TicketTest` | Guest redirects, sign in, opening a ticket, a policy edit not moving a running ticket, validation, the live-by-default queue and its filters, claiming a ticket, first reply stamping the clock once, canned reply counting, pausing for the customer versus a third party, a second pause returning an error instead of a 500, resolving a paused ticket, reopening, and placeholder rendering |
| `PortalTest` | Reading a ticket by reference without a login, an unknown reference, a customer reply resuming the clock and pushing the deadline, empty replies, and the customer page showing only agent replies |
| `WorkloadTest` | Per-agent open, breached and at-risk counts, the unassigned count, and the next deadline |

## Decisions worth arguing about

- **Calendar minutes, not business hours.** A policy of 240 minutes means four hours at 3am as well
  as at 3pm. Business-hour calendars need a holiday table per customer and a much bigger service;
  pretending to support them would be worse than being explicit.
- **The policy is copied onto the ticket.** A live policy would mean a change today silently
  rewrites yesterday's promise. The cost is that raising a policy does not help tickets already open.
- **Pausing is explicit, not automatic.** Marking a ticket "waiting on customer" pauses it, but an
  agent can also pause for a third party without changing what the customer sees.
- **The reference is the customer's only credential.** No password, no email link. It is short
  enough to read out on a call, which is how support actually works, and it is the reason the portal
  shows nothing but that one ticket.
- **One queue, sorted by deadline.** Priority is a badge, not a sort order. The ticket that will
  breach next is the one that needs attention, whatever its label.

## If this went to production

Add business-hour calendars per customer with holidays, send the portal link by email with a signed
expiry, queue notification mail, record agent working hours so workload means "capacity left"
rather than "tickets owned", and add an audit log for policy edits.

## License

MIT. See [LICENSE](LICENSE).
