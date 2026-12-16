<?php

namespace App\Listeners;

use App\Events\TicketChanged;
use App\Models\AppSetting;
use App\Models\EmailTemplate;
use App\Models\StoredFile;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Email\Mailer;

use function Illuminate\Support\defer;

/**
 * Emails the people involved in a ticket when something happens to it, using
 * the built-in templates. Sent after the response so pages stay fast.
 *
 * Never emailed: whoever caused the change, people who turned that email off
 * in Settings, and people who can't see the ticket.
 */
class SendTicketEmails
{
    public function __construct(private Mailer $mailer) {}

    public function handle(TicketChanged $event): void
    {
        $ticketId = $event->ticket->id;
        $type = $event->type;
        $actor = $event->actor;

        defer(function () use ($ticketId, $type, $actor): void {
            $ticket = Ticket::find($ticketId);
            if ($ticket !== null) {
                $this->send($ticket, $type, $actor);
            }
        });
    }

    public function send(Ticket $ticket, string $type, User $actor): void
    {
        if ($type === 'noted') {
            $this->sendNoteMentions($ticket, $actor);

            return;
        }

        $template = EmailTemplate::where('key', EmailTemplate::TICKET_EVENTS[$type] ?? null)->first();
        if ($template === null) {
            return;
        }

        $people = match ($type) {
            'created', 'assigned' => [$ticket->assignee],
            default => [$ticket->requester, $ticket->assignee, ...$this->followers($ticket)],
        };

        $recipients = [];
        foreach (array_filter($people) as $person) {
            if ($person->is($actor) || ! $person->wantsEmail($type) || ! $person->can('tickets.view') || ! $ticket->isVisibleTo($person)) {
                continue;
            }
            $recipients[strtolower($person->email)] = $person->name;
        }

        // People @mentioned get the mention email instead of the reply email.
        $mentioned = [];
        if ($type === 'replied' && ($latest = $ticket->comments()->latest('id')->first()) !== null) {
            foreach (TicketActivity::mentionedPeople((string) $latest->body, $ticket, $actor) as $person) {
                $address = strtolower($person->email);
                unset($recipients[$address]);
                if ($person->wantsEmail('mentioned')) {
                    $mentioned[$address] = $person->name;
                }
            }
        }

        if ($type === 'created') {
            foreach (AppSetting::get('mail.category_recipients', [])[$ticket->category] ?? [] as $address) {
                $recipients[strtolower($address)] ??= $address;
            }
        }

        $reply = $type === 'replied' ? $ticket->comments()->latest('id')->first() : null;
        $values = [
            'ticket' => Mailer::ticketValues($ticket),
            'actor' => ['name' => $actor->name, 'username' => $actor->username],
            'reply' => ['body' => (string) $reply?->body],
        ];

        // Files aren't attached to automatic emails (to keep them small); say they're there.
        $attachments = match (true) {
            $type === 'created' => StoredFile::where('attachable_type', 'ticket')->where('attachable_id', (string) $ticket->id)->count(),
            $reply !== null => StoredFile::where('attachable_type', 'ticket_reply')->where('attachable_id', (string) $reply->id)->count(),
            default => 0,
        };
        $body = $template->body.($attachments > 0 ? "\n\n{$attachments} attached ".str('file')->plural($attachments).'. Open the ticket to see '.($attachments === 1 ? 'it' : 'them').'.' : '');

        $this->mailer->send($recipients, $template->subject, $body, $values, 'ticket', $actor, route('tickets.show', $ticket), Mailer::templateAttachments($template));

        $mentionTemplate = $mentioned === [] ? null : EmailTemplate::where('key', EmailTemplate::TICKET_EVENTS['mentioned'])->first();
        if ($mentionTemplate !== null) {
            $this->mailer->send($mentioned, $mentionTemplate->subject, $mentionTemplate->body, $values, 'ticket', $actor, route('tickets.show', $ticket), Mailer::templateAttachments($mentionTemplate));
        }
    }

    /**
     * An internal note only emails the people it @mentions who edit tickets,
     * with the mention email.
     */
    private function sendNoteMentions(Ticket $ticket, User $actor): void
    {
        $note = $ticket->activities()->where('type', 'note')->reorder()->latest('id')->first();
        $template = EmailTemplate::where('key', EmailTemplate::TICKET_EVENTS['mentioned'])->first();
        if ($note === null || $template === null) {
            return;
        }

        $mentioned = [];
        foreach (TicketActivity::mentionedPeople((string) $note->body, $ticket, $actor) as $person) {
            if ($person->can('tickets.edit') && $person->wantsEmail('mentioned')) {
                $mentioned[strtolower($person->email)] = $person->name;
            }
        }
        if ($mentioned === []) {
            return;
        }

        $values = [
            'ticket' => Mailer::ticketValues($ticket),
            'actor' => ['name' => $actor->name, 'username' => $actor->username],
            'reply' => ['body' => (string) $note->body],
        ];
        $this->mailer->send($mentioned, $template->subject, $template->body, $values, 'ticket', $actor, route('tickets.show', $ticket), Mailer::templateAttachments($template));
    }

    /**
     * People following the ticket (they get replies and status changes).
     *
     * @return list<User>
     */
    private function followers(Ticket $ticket): array
    {
        $ids = $ticket->followers()->pluck('user_id')->map(fn ($id): int => (int) $id)->all();

        return $ids === [] ? [] : User::whereKey($ids)->get()->all();
    }
}
