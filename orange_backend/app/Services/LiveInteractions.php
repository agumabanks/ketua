<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB, Log};

class LiveInteractions
{
    public static function admitted(string $id, int $user)
    {
        $room = LiveAccess::room($id, $user);
        if ((int) $room->host_id !== $user && !DB::table('live_room_members')->where('room_id', $id)
            ->where('user_id', $user)->whereNotNull('admitted_at')->exists()) {
            throw new \DomainException('Join this live before interacting.');
        }
        return $room;
    }

    public static function wake(string $room): void
    {
        // Publish no personal or payment payload. Each client fetches its own authorized view.
        DB::afterCommit(function () use ($room) {
            try {
                app(LiveMedia::class)->broadcast($room, ['refresh' => true]);
            } catch (\Throwable $e) {
                Log::notice('Live event delivery deferred to catch-up.');
            }
        });
    }

    public static function arrival(object $room, int $user): void
    {
        if ((int)$room->host_id === $user) return;
        $member = DB::table('live_room_members')->where('room_id',$room->id)->where('user_id',$user)->lockForUpdate()->first();
        if (!$member || $member->arrival_notified_at) return;
        DB::table('live_room_members')->where('room_id',$room->id)->where('user_id',$user)->update(['arrival_notified_at'=>now()]);
        $vip = (bool)$room->private || PremiumAccess::plan($user) !== 'free';
        if (!$vip) return;
        DB::table('live_room_events')->insert(['room_id'=>$room->id,'user_id'=>$user,'type'=>'arrival','payload'=>json_encode(['vip'=>true]),'created_at'=>now(),'updated_at'=>now()]);
        self::wake($room->id);
    }

    public static function gift($transaction, $gift): void
    {
        if (!str_starts_with((string) $transaction->context, 'live:')) {
            return;
        }
        $room = substr($transaction->context, 5);
        DB::table('live_room_events')->insert([
            'room_id' => $room, 'user_id' => $transaction->sender_id, 'type' => 'gift',
            'gift_transaction_id' => $transaction->id, 'body' => $transaction->request_text,
            'request_state' => $transaction->request_text ? 'sent' : null,
            'payload' => json_encode(['gift_name' => $gift->name, 'quantity' => (int) $transaction->quantity, 'coins' => (int) $transaction->coin_price]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        self::wake($room);
    }

    public static function event($event, int $viewer, int $host, array $names): array
    {
        $private = $viewer === $host || $viewer === (int) $event->user_id;
        return [
            'id' => (int) $event->id, 'user_id' => (int) $event->user_id,
            'name' => $names[$event->user_id] ?? 'Member', 'type' => $event->type,
            'body' => $event->deleted_at ? null : ($event->type === 'comment' || $private ? $event->body : null),
            'deleted' => (bool) $event->deleted_at,
            'gift' => $event->type === 'gift' ? (json_decode($event->payload ?? '{}', true) ?? []) : null,
            'request_state' => $private ? $event->request_state : null,
            'created_at' => \Carbon\Carbon::parse($event->created_at,'UTC')->toIso8601String(),
        ];
    }
}
