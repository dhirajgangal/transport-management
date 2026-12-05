<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Models\SupportTicket;
use App\Domain\Platform\Models\SupportTicketMessage;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class SupportTicketService
{
    public function __construct(private readonly PlatformNotificationService $notifications) {}

    /**
     * @param  array{subject: string, body: string, priority?: string}  $data
     */
    public function open(Company $company, User $author, array $data): SupportTicket
    {
        return DB::transaction(function () use ($company, $author, $data) {
            $ticket = SupportTicket::query()->create([
                'company_id' => $company->id,
                'number' => 'TMP',
                'subject' => $data['subject'],
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'open',
                'created_by' => $author->id,
            ]);
            $ticket->number = 'TK-'.str_pad((string) $ticket->id, 4, '0', STR_PAD_LEFT);
            $ticket->save();
            $this->message($ticket, $author, $data['body']);
            $this->notifications->record(
                'support_request',
                'Support request submitted',
                $company->name.' · '.$ticket->number.' · '.$ticket->subject,
                $company->id,
                'ticket:'.$ticket->id.':opened',
            );

            return $ticket->fresh(['company', 'messages.author']);
        });
    }

    /**
     * @param  array{status?: string, priority?: string, resolution?: string|null}  $data
     */
    public function update(SupportTicket $ticket, array $data): SupportTicket
    {
        if (array_key_exists('priority', $data)) {
            $ticket->priority = $data['priority'];
        }
        if (array_key_exists('status', $data)) {
            $ticket->status = $data['status'];
            $ticket->resolved_at = $data['status'] === 'resolved' ? ($ticket->resolved_at ?? now()) : null;
            if ($data['status'] !== 'resolved') {
                $ticket->resolution = null;
            }
        }
        if (array_key_exists('resolution', $data)) {
            $ticket->resolution = $data['resolution'];
        }
        $ticket->save();

        return $ticket->fresh(['company', 'messages.author']);
    }

    public function reply(SupportTicket $ticket, User $author, string $body, bool $fromTenant): SupportTicket
    {
        $message = $this->message($ticket, $author, $body);
        if (! $fromTenant) {
            $this->notifications->record(
                'support_reply',
                'Support replied',
                $ticket->number.' · '.$ticket->subject,
                $ticket->company_id,
                'ticket-message:'.$message->id,
            );
        }
        if ($fromTenant && $ticket->status === 'resolved') {
            $ticket->status = 'open';
            $ticket->resolved_at = null;
            $ticket->resolution = null;
            $ticket->save();
        }

        return $ticket->fresh(['company', 'messages.author']);
    }

    public function list(?int $companyId, ?string $status, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = SupportTicket::query()->with('company')->latest('updated_at');
        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }
        if ($status !== null && $status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }
        if ($search !== null && $search !== '') {
            $query->where(function ($row) use ($search): void {
                $row->where('subject', 'like', '%'.$search.'%')
                    ->orWhere('number', 'like', '%'.$search.'%')
                    ->orWhereHas('company', fn ($company) => $company->where('name', 'like', '%'.$search.'%'));
            });
        }
        $page = $query->paginate($perPage);
        $page->getCollection()->transform(fn (SupportTicket $ticket) => $this->summary($ticket));

        return $page;
    }

    public function findForCompany(int $id, int $companyId): SupportTicket
    {
        return SupportTicket::query()
            ->with(['company', 'messages.author'])
            ->whereKey($id)
            ->where('company_id', $companyId)
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(SupportTicket $ticket): array
    {
        $ticket->loadMissing(['company', 'messages.author']);

        return [
            ...$this->summary($ticket),
            'resolution' => $ticket->resolution,
            'messages' => $ticket->messages->map(fn (SupportTicketMessage $message) => [
                'id' => $message->id,
                'body' => $message->body,
                'author_name' => $message->author?->name,
                'author_side' => $message->author?->is_platform_admin ? 'platform' : 'tenant',
                'created_at' => $message->created_at?->toISOString(),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(SupportTicket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'number' => $ticket->number,
            'subject' => $ticket->subject,
            'priority' => $ticket->priority,
            'status' => $ticket->status,
            'company' => $ticket->company ? ['id' => $ticket->company->id, 'name' => $ticket->company->name] : null,
            'updated_at' => $ticket->updated_at?->toISOString(),
        ];
    }

    private function message(SupportTicket $ticket, User $author, string $body): SupportTicketMessage
    {
        $message = $ticket->messages()->create(['user_id' => $author->id, 'body' => $body]);
        $ticket->touch();

        return $message;
    }
}
