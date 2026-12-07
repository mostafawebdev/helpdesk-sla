<?php

namespace Database\Seeders;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Models\CannedReply;
use App\Models\Reply;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SlaClock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Invented demo data: three agents, four SLA policies, sixteen tickets spread
 * across every clock state so each screen has something real to show.
 */
class DatabaseSeeder extends Seeder
{
    public function run(SlaClock $clock): void
    {
        $mariam = User::factory()->create([
            'name' => 'Mariam Haddad',
            'email' => 'mariam@beacondesk.example',
            'password' => 'password',
        ]);
        $youssef = User::factory()->create([
            'name' => 'Youssef Kamal',
            'email' => 'youssef@beacondesk.example',
            'password' => 'password',
        ]);
        $dina = User::factory()->create([
            'name' => 'Dina Farouk',
            'email' => 'dina@beacondesk.example',
            'password' => 'password',
        ]);

        foreach ([
            ['low', 480, 2880],
            ['normal', 240, 1440],
            ['high', 60, 480],
            ['urgent', 15, 240],
        ] as [$priority, $firstResponse, $resolution]) {
            SlaPolicy::create([
                'priority' => $priority,
                'first_response_minutes' => $firstResponse,
                'resolution_minutes' => $resolution,
            ]);
        }

        $canned = [
            ['We have your ticket', "Hi {{requester_name}},\n\nThanks for writing in. This is {{ticket_reference}}: {{ticket_subject}}. I am looking at it now and will come back with an answer today.\n\nMariam"],
            ['Waiting on the shipping team', "Hi {{requester_name}},\n\nI have asked our shipping team about {{ticket_reference}}. The clock on this ticket is paused while we wait for them, so you are not charged for our internal delay.\n\nMariam"],
            ['Need one more detail', "Hi {{requester_name}},\n\nTo reproduce this I need the order number and the browser you used. Reply here and the ticket picks up where we left off.\n\nMariam"],
            ['Fixed and deployed', "Hi {{requester_name}},\n\nThe fix for {{ticket_reference}} went out ten minutes ago. Please refresh and try again. If it still fails, reply here and I will reopen it.\n\nMariam"],
            ['Closing for now', "Hi {{requester_name}},\n\nI have not heard back, so I am closing {{ticket_reference}}. Reply to this page any time and it opens again with the same reference.\n\nMariam"],
            ['Billing correction', "Hi {{requester_name}},\n\nThe duplicate charge on {{ticket_reference}} has been refunded. It usually lands in three to five working days.\n\nDina"],
        ];

        foreach ($canned as [$title, $body]) {
            CannedReply::create(['title' => $title, 'body' => $body, 'use_count' => 0]);
        }

        $agents = [$mariam, $youssef, $dina];

        $tickets = [
            // [subject, requester, priority, minutes ago, agent, scenario]
            ['Checkout returns a 500 when the shipping step loads', 'Salma Adel', 'urgent', 8, 0, 'on_track'],
            ['Invoice shows the old VAT rate', 'Omar Fathy', 'high', 42, 1, 'at_risk'],
            ['Cannot download last month\'s statements', 'Nour Hassan', 'normal', 180, 2, 'on_track'],
            ['Two seats billed instead of one', 'Karim Shawky', 'high', 95, 0, 'breached'],
            ['Password reset email never arrives', 'Hala Mostafa', 'urgent', 240, 1, 'breached'],
            ['Export to CSV is missing the currency column', 'Tarek Nabil', 'normal', 300, 2, 'paused_customer'],
            ['Webhook retries keep firing after a 200', 'Yara Fouad', 'high', 120, 0, 'paused_third_party'],
            ['Wrong delivery address on the confirmation', 'Ahmed Sabry', 'urgent', 30, 1, 'at_risk'],
            ['Add a second admin to the workspace', 'Laila Zaki', 'low', 600, 2, 'on_track'],
            ['Dashboard shows zero for yesterday', 'Mona Halim', 'normal', 420, 0, 'resolved_met'],
            ['Refund requested for a cancelled plan', 'Hesham Adel', 'high', 1440, 1, 'resolved_missed'],
            ['API key rotation broke our integration', 'Rana Ibrahim', 'urgent', 200, 2, 'replied'],
            ['Question about the enterprise plan limits', 'Sherif Naguib', 'low', 900, null, 'on_track'],
            ['Mobile app crashes on the profile screen', 'Doaa Kamel', 'high', 60, 0, 'at_risk'],
            ['Duplicate charge on the October invoice', 'Amr Soliman', 'normal', 1800, 1, 'resolved_met'],
            ['Need the data processing agreement as a PDF', 'Nadia Rashed', 'low', 2400, null, 'on_track'],
        ];

        foreach ($tickets as [$subject, $requester, $priority, $minutesAgo, $agentIndex, $scenario]) {
            $openedAt = Carbon::now()->subMinutes($minutesAgo);

            $ticket = new Ticket([
                'subject' => $subject,
                'body' => "Hi,\n\n{$subject}. This started happening today and it is blocking us. Can you take a look?\n\nThanks,\n{$requester}",
                'requester_name' => $requester,
                'requester_email' => strtolower(str_replace(' ', '.', $requester)).'@customer.example',
                'status' => TicketStatus::Open,
                'priority' => Priority::from($priority),
                'assignee_id' => $agentIndex === null ? null : $agents[$agentIndex]->id,
            ]);

            $clock->start($ticket, SlaPolicy::for(Priority::from($priority)), $openedAt);
            $ticket->created_at = $openedAt;
            $ticket->updated_at = $openedAt;
            $ticket->save();

            $this->applyScenario($clock, $ticket, $scenario, $agents, $openedAt);
        }
    }

    /** @param  list<User>  $agents */
    private function applyScenario(SlaClock $clock, Ticket $ticket, string $scenario, array $agents, Carbon $openedAt): void
    {
        $agent = $ticket->assignee ?? $agents[0];

        switch ($scenario) {
            case 'at_risk':
                $this->reply($ticket, $agent, "Thanks for the detail. I can reproduce it and I am checking the configuration now.", $openedAt->copy()->addMinutes(3));
                break;

            case 'breached':
                break;

            case 'paused_customer':
                $this->reply($ticket, $agent, "I need the order number to go further. Reply here and the clock picks up again.", $openedAt->copy()->addMinutes(12));
                $clock->pause($ticket, \App\Models\TicketPause::WAITING_ON_CUSTOMER, $agent->id, $openedAt->copy()->addMinutes(20));
                $ticket->status = TicketStatus::PendingCustomer;
                $ticket->save();
                break;

            case 'paused_third_party':
                $this->reply($ticket, $agent, "I have escalated this to our platform team. The clock is paused while they look at the retry queue.", $openedAt->copy()->addMinutes(9));
                $clock->pause($ticket, \App\Models\TicketPause::WAITING_ON_THIRD_PARTY, $agent->id, $openedAt->copy()->addMinutes(30));
                break;

            case 'resolved_met':
                $this->reply($ticket, $agent, "That is fixed on our side. Refresh the page and the figures will be there.", $openedAt->copy()->addMinutes(15));
                $ticket->first_responded_at = $openedAt->copy()->addMinutes(15);
                $ticket->status = TicketStatus::Resolved;
                $ticket->resolved_at = $openedAt->copy()->addMinutes(70);
                $ticket->save();
                break;

            case 'resolved_missed':
                $this->reply($ticket, $agent, "Sorry for the wait. The refund is processed and you should see it in three days.", $openedAt->copy()->addMinutes($ticket->resolution_minutes + 45));
                $ticket->first_responded_at = $openedAt->copy()->addMinutes($ticket->resolution_minutes + 45);
                $ticket->status = TicketStatus::Resolved;
                $ticket->resolved_at = $openedAt->copy()->addMinutes($ticket->resolution_minutes + 60);
                $ticket->save();
                break;

            case 'replied':
                $this->reply($ticket, $agent, "I have rotated the key and the old one stays valid for an hour so your deploy can finish.", $openedAt->copy()->addMinutes(11));
                break;
        }
    }

    private function reply(Ticket $ticket, User $agent, string $body, Carbon $at): void
    {
        $reply = new Reply([
            'ticket_id' => $ticket->id,
            'author_type' => Reply::AGENT,
            'user_id' => $agent->id,
            'author_name' => $agent->name,
            'body' => $body,
        ]);

        $reply->created_at = $at;
        $reply->updated_at = $at;
        $reply->save();

        if ($ticket->first_responded_at === null) {
            $ticket->first_responded_at = $at;
            $ticket->save();
        }
    }
}
