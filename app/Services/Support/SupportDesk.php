<?php

namespace App\Services\Support;

use App\Models\SupportEnquiry;
use App\Models\SupportEvent;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Everything that changes an enquiry goes through here, so each change leaves a row in its audit trail and the times that matter (first answer,
 * resolution) are written once and truthfully.
 */
final class SupportDesk
{
    public function __construct(private readonly SupportAttachments $files, private readonly SupportRouting $routing, private readonly SupportNotices $notices) {}

    /**
     * Save a new enquiry, once. The same `submission_token` twice gives back the first enquiry, so a double click or a refresh cannot make two.
     *
     * @param  array<string, mixed>  $data  already validated
     * @param  array<int, mixed>  $files
     */
    public function submit(array $data, array $files, ?User $user, string $ip): SupportEnquiry
    {
        if ($existing = SupportEnquiry::where('submission_token', $data['submission_token'])->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($data, $files, $user, $ip) {
            $enquiry = SupportEnquiry::create([
                'reference' => SupportEnquiry::newReference(),
                'submission_token' => $data['submission_token'],
                'user_id' => $user?->id,
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'business_name' => $this->nullable($data['business_name'] ?? null),
                'account_email' => $this->nullable(isset($data['account_email']) ? mb_strtolower((string) $data['account_email']) : null),
                'department' => $data['department'],
                'routed_to' => $this->routing->isDepartment($data['department']) ? $data['department'] : 'general',
                'platform' => $this->nullable($data['platform'] ?? null),
                'subject' => $this->nullable($data['subject'] ?? null),
                'message' => $data['message'],
                'status' => SupportEnquiry::RECEIVED,
                'ip_hash' => hash('sha256', $ip.config('app.key')),
                'last_activity_at' => now(),
            ]);

            $this->files->store($enquiry, $files);
            $this->log($enquiry, null, 'created', ['department' => $enquiry->department, 'platform' => $enquiry->platform]);

            return $enquiry;
        });
    }

    /** A reply in the thread, from the person or from staff. A staff reply is the first answer if none was given yet. */
    public function reply(SupportEnquiry $enquiry, User $author, string $body, bool $staff, array $files = []): SupportMessage
    {
        if (! $enquiry->isOpenForReplies()) {
            throw ValidationException::withMessages(['body' => 'This enquiry is closed. Send a new message from the contact page and mention the reference.']);
        }

        return DB::transaction(function () use ($enquiry, $author, $body, $staff, $files) {
            $message = SupportMessage::create([
                'support_enquiry_id' => $enquiry->id, 'author_kind' => $staff ? 'staff' : 'person', 'author_user_id' => $author->id, 'internal' => false, 'body' => $body,
            ]);
            $this->files->store($enquiry, $files, $message);

            $changes = ['last_activity_at' => now()];
            if ($staff) {
                $changes['first_response_at'] = $enquiry->first_response_at ?? now();
                $changes['status'] = SupportEnquiry::AWAITING_USER;
                $changes['resolved_at'] = null;
            } elseif (in_array($enquiry->status, [SupportEnquiry::AWAITING_USER, SupportEnquiry::RESOLVED], true)) {
                $changes['status'] = SupportEnquiry::OPEN;
                $changes['resolved_at'] = null;
            }
            $enquiry->forceFill($changes)->save();

            $this->log($enquiry, $author, $staff ? 'staff_replied' : 'person_replied');

            // After the work is committed, so a rolled-back reply tells nobody.
            DB::afterCommit(fn () => $staff
                ? $this->notices->staffReplied($enquiry->fresh(), $message->id, $author)
                : $this->notices->personReplied($enquiry->fresh(), $message->id, $author));

            return $message;
        });
    }

    /** A note for staff only. It is never sent to the person and never shown to them. */
    public function note(SupportEnquiry $enquiry, User $staff, string $body): SupportMessage
    {
        $message = SupportMessage::create(['support_enquiry_id' => $enquiry->id, 'author_kind' => 'staff', 'author_user_id' => $staff->id, 'internal' => true, 'body' => $body]);
        $enquiry->forceFill(['last_activity_at' => now()])->save();
        $this->log($enquiry, $staff, 'note_added');

        return $message;
    }

    public function setStatus(SupportEnquiry $enquiry, User $staff, string $status): void
    {
        if (! array_key_exists($status, (array) config('support.statuses')) || $status === $enquiry->status) {
            return;
        }

        $from = $enquiry->status;
        $changes = ['status' => $status, 'last_activity_at' => now()];
        if ($status === SupportEnquiry::RESOLVED) {
            $changes['resolved_at'] = $enquiry->resolved_at ?? now();
        }
        if ($status === SupportEnquiry::CLOSED) {
            $changes['closed_at'] = now();
            $changes['resolved_at'] = $enquiry->resolved_at ?? now();
        }
        if (in_array($status, [SupportEnquiry::OPEN, SupportEnquiry::IN_PROGRESS, SupportEnquiry::AWAITING_USER], true)) {
            $changes['resolved_at'] = null;
            $changes['closed_at'] = null;
        }

        $enquiry->forceFill($changes)->save();
        $event = $this->log($enquiry, $staff, 'status_changed', ['from' => $from, 'to' => $status]);
        $this->notices->statusChanged($enquiry->fresh(), $event->id, $staff);
    }

    public function assign(SupportEnquiry $enquiry, User $staff, ?User $to): void
    {
        $enquiry->forceFill(['assigned_to' => $to?->id, 'last_activity_at' => now()])->save();

        if ($to !== null && $enquiry->status === SupportEnquiry::RECEIVED) {
            $enquiry->forceFill(['status' => SupportEnquiry::OPEN])->save();
        }

        $event = $this->log($enquiry, $staff, 'assigned', ['to' => $to?->id]);
        $this->notices->assigned($enquiry->fresh(), $to, $event->id, $staff);
    }

    /** @param  array<string, mixed>|null  $detail */
    public function log(SupportEnquiry $enquiry, ?User $actor, string $type, ?array $detail = null): SupportEvent
    {
        return SupportEvent::create(['support_enquiry_id' => $enquiry->id, 'actor_user_id' => $actor?->id, 'type' => $type, 'detail' => $detail]);
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
