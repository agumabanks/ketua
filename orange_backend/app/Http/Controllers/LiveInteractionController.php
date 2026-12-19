<?php

namespace App\Http\Controllers;

use App\Services\{LiveInteractions, LiveMedia};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LiveInteractionController extends Controller
{
    private function me(): int
    {
        return (int) auth('app_users')->id();
    }

    private function admitted(string $id)
    {
        try {
            return LiveInteractions::admitted($id, $this->me());
        } catch (\DomainException $e) {
            abort(403, $e->getMessage());
        }
    }

    public function events(Request $request)
    {
        $v = $request->validate(['room_id' => 'required|uuid', 'after' => 'nullable|integer|min:0']);
        try {
            $room = LiveInteractions::admitted($v['room_id'], $this->me());
        } catch (\DomainException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage(), 'code' => 'live_access_denied'], 403);
        }

        $after = (int) ($v['after'] ?? 0);
        $query = DB::table('live_room_events')->where('room_id', $room->id)->when($this->me() !== (int)$room->host_id, fn($q)=>$q->where('type','!=','arrival'));
        $rows = $after
            ? $query->where('id', '>', $after)->orderBy('id')->limit(100)->get()
            : $query->orderByDesc('id')->limit(60)->get()->reverse()->values();
        // Snapshots make moderation and request changes visible without replaying gifts.
        $requests = DB::table('live_room_events')->where('room_id', $room->id)
            ->whereNotNull('request_state')->whereNull('deleted_at')
            ->when($this->me() !== (int) $room->host_id, fn ($q) => $q->where('user_id', $this->me()))
            ->orderByDesc('id')->limit(50)->get();
        $comments = DB::table('live_room_events')->where('room_id', $room->id)->where('type', 'comment')
            ->orderByDesc('id')->limit(30)->get()->reverse()->values();
        $names = DB::table('users')->whereIn('id', $rows->concat($requests)->concat($comments)->pluck('user_id')->unique())
            ->pluck('fullname', 'id')->all();
        $resource = fn ($e) => LiveInteractions::event($e, $this->me(), (int) $room->host_id, $names);

        return response()->json([
            'status' => true,
            'data' => $rows->map($resource)->values(),
            'comments' => $comments->map($resource)->values(),
            'cursor' => $rows->max('id') ?? $after,
            'has_more' => $after > 0 && $rows->count() === 100,
            'requests' => $requests->map($resource)->values(),
            'comments_enabled' => (bool) $room->comments_enabled,
            'show_viewer_count' => (bool)($room->show_viewer_count??true),
            'chat_muted' => (bool) DB::table('live_room_members')->where('room_id', $room->id)->where('user_id', $this->me())->value('chat_muted'),
            'coins_received' => (int) DB::table('gift_transactions')->where('context', 'live:'.$room->id)->sum('coin_price'),
            'wallet' => (int) DB::table('users')->where('id', $this->me())->value('wallet'),
        ]);
    }

    public function comment(Request $request)
    {
        $v = $request->validate(['room_id' => 'required|uuid', 'body' => 'required|string|max:240']);
        $body = trim($v['body']);
        abort_if($body === '', 422, 'Write a comment.');

        return DB::transaction(function () use ($v, $body) {
            // Serialize comments with host moderation and room closure.
            DB::table('live_rooms')->where('id', $v['room_id'])->lockForUpdate()->first();
            $room = $this->admitted($v['room_id']);
            abort_unless($room->comments_enabled, 403, 'Comments are paused.');
            abort_if(DB::table('live_room_members')->where('room_id', $room->id)->where('user_id', $this->me())->value('chat_muted'), 403, 'Your comments are muted in this live.');
            $recent = DB::table('live_room_events')->where('user_id', $this->me())->where('type', 'comment')
                ->where('created_at', '>', now()->subSeconds(10))->count();
            abort_if($recent >= 3, 429, 'Give others a moment to comment.');

            DB::table('live_room_events')->insert([
                'room_id' => $room->id, 'user_id' => $this->me(), 'type' => 'comment',
                'body' => $body, 'created_at' => now(), 'updated_at' => now(),
            ]);
            LiveInteractions::wake($room->id);
            return response()->json(['status' => true]);
        });
    }

    public function requestState(Request $request)
    {
        $v = $request->validate([
            'room_id' => 'required|uuid', 'event_id' => 'required|integer|min:1',
            'state' => 'required|in:accepted,declined,completed',
        ]);
        return DB::transaction(function () use ($v) {
            DB::table('live_rooms')->where('id', $v['room_id'])->lockForUpdate()->first();
            $room = $this->admitted($v['room_id']);
            abort_unless((int) $room->host_id === $this->me(), 403);
            $event = DB::table('live_room_events')->where('room_id', $room->id)->where('id', $v['event_id'])->lockForUpdate()->first();
            abort_unless($event && $event->type === 'gift' && $event->request_state, 404);
            if ($event->request_state === $v['state']) {
                return response()->json(['status' => true]);
            }
            $allowed = ($event->request_state === 'sent' && in_array($v['state'], ['accepted', 'declined'], true))
                || ($event->request_state === 'accepted' && $v['state'] === 'completed');
            abort_unless($allowed, 409, 'This request has already been handled.');

            // This changes fulfilment status only. The original gift stays delivered.
            DB::table('live_room_events')->where('id', $event->id)->update(['request_state' => $v['state'], 'updated_at' => now()]);
            LiveInteractions::wake($room->id);
            return response()->json(['status' => true]);
        });
    }

    public function moderate(Request $request, LiveMedia $media)
    {
        $v = $request->validate([
            'room_id' => 'required|uuid', 'action' => 'required|in:comments,audience,delete,mute,remove',
            'enabled' => 'required_if:action,comments,audience,mute|boolean',
            'event_id' => 'required_if:action,delete|integer',
            'user_id' => 'required_if:action,mute,remove|integer',
        ]);
        DB::transaction(function () use ($v) {
            DB::table('live_rooms')->where('id', $v['room_id'])->lockForUpdate()->first();
            $room = $this->admitted($v['room_id']);
            abort_unless((int) $room->host_id === $this->me(), 403);
            if ($v['action'] === 'audience') {
                DB::table('live_rooms')->where('id',$room->id)->update(['show_viewer_count'=>$v['enabled']]);
            } elseif ($v['action'] === 'comments') {
                DB::table('live_rooms')->where('id', $room->id)->update(['comments_enabled' => $v['enabled']]);
            } elseif ($v['action'] === 'delete') {
                DB::table('live_room_events')->where('id', $v['event_id'])->where('room_id', $room->id)->where('type', 'comment')
                    ->update(['body' => null, 'deleted_at' => now(), 'updated_at' => now()]);
            } else {
                abort_if((int) $v['user_id'] === $this->me(), 422);
                $member = DB::table('live_room_members')->where('room_id', $room->id)->where('user_id', $v['user_id']);
                abort_unless((clone $member)->exists(), 404);
                $member->update($v['action'] === 'mute' ? ['chat_muted' => $v['enabled']] : ['removed' => true]);
            }
            LiveInteractions::wake($room->id);
        });
        if ($v['action'] === 'remove') {
            $media->call('RemoveParticipant', ['room' => $v['room_id'], 'identity' => 'user-'.$v['user_id']]);
        }
        return response()->json(['status' => true]);
    }
}
