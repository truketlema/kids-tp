<?php

namespace App\Services;

use App\Models\Family;
use App\Models\User;
use App\Notifications\FamilyEventNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FamilyNotificationService
{
    private const DEFAULT_PREFERENCES = [
        'points_recorded' => true,
        'activity_assignment_changed' => true,
        'family_access_changed' => true,
    ];

    public function notifyFamilyParents(
        Family $family,
        User $actor,
        string $event,
        string $title,
        string $message,
        array $metadata = [],
    ): void {
        $this->notifyRecipients(
            $family->users()->get(),
            $event,
            $title,
            $message,
            $metadata,
        );
    }

    public function notifyOtherParents(
        Family $family,
        User $actor,
        string $event,
        string $title,
        string $message,
        array $metadata = [],
    ): void {
        $this->notifyRecipients(
            $family->users()
                ->where('id', '!=', $actor->id)
                ->get(),
            $event,
            $title,
            $message,
            $metadata,
        );
    }

    private function notifyRecipients(
        iterable $recipients,
        string $event,
        string $title,
        string $message,
        array $metadata,
    ): void {
        $now = now();
        $rows = [];
        $payload = json_encode([
            'event' => $event,
            'title' => $title,
            'message' => $message,
            'metadata' => $metadata,
        ]);

        foreach ($recipients as $recipient) {
            $preferences = array_replace(
                self::DEFAULT_PREFERENCES,
                $recipient->notification_preferences ?? [],
            );

            if (! ($preferences[$event] ?? false)) {
                continue;
            }

            $rows[] = [
                'id' => (string) Str::uuid(),
                'type' => FamilyEventNotification::class,
                'notifiable_type' => $recipient->getMorphClass(),
                'notifiable_id' => $recipient->id,
                'data' => $payload,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('notifications')->insert($rows);
        }
    }
}
