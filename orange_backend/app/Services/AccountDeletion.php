<?php
namespace App\Services;

use App\Models\Users;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Illuminate\Support\Str;

/** Database deletion is atomic. File removal uses a committed, retryable outbox. */
class AccountDeletion
{
    public static function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $user = Users::whereKey($id)->lockForUpdate()->first();
            if (!$user) return;
            if(Schema::hasColumn('place_reservations','payment_status')){
                $paidBookings=DB::table('place_reservations as r')->join('place_listings as p','p.id','=','r.listing_id')
                    ->where('r.payment_status','paid')->where('r.status','confirmed')
                    ->where(fn($q)=>$q->where('r.user_id',$id)->orWhere('p.owner_id',$id))
                    ->whereExists(fn($q)=>$q->selectRaw('1')->from('place_reservation_slots as rs')->join('place_slots as s','s.id','=','rs.slot_id')->whereColumn('rs.reservation_id','r.id')->where('s.ends_at','>',now()))->exists();
                if($paidBookings)throw \Illuminate\Validation\ValidationException::withMessages(['account'=>'Cancel/refund active paid bookings before deleting this account.']);
            }
            if(Schema::hasColumn('experience_tickets','payment_order_id')){
                $paidTickets=DB::table('experience_tickets as t')->join('experiences as e','e.id','=','t.experience_id')->whereNotNull('t.payment_order_id')->where('t.status','confirmed')->where('e.ends_at','>',now())->where(fn($q)=>$q->where('t.user_id',$id)->orWhere('e.owner_id',$id))->exists();
                if($paidTickets)throw \Illuminate\Validation\ValidationException::withMessages(['account'=>'Resolve active paid event tickets before deleting this account.']);
            }
            if(Schema::hasTable('earning_withdrawals') && DB::table('earning_withdrawals')->where('user_id',$id)->whereIn('status',['requested','approved'])->exists())throw \Illuminate\Validation\ValidationException::withMessages(['account'=>'Resolve pending withdrawals before deleting this account.']);
            $files = [];
            $collect = function ($query, array $columns, string $disk = 'public') use (&$files) {
                foreach ($query->get($columns) as $row) foreach ($columns as $column) {
                    $path = $row->$column ?? null;
                    if (is_string($path) && $path !== '') $files[] = ['disk'=>$disk, 'path'=>$path];
                }
            };
            foreach (['images'=>['image'], 'stories'=>['content'], 'live_application'=>['intro_video'], 'short_videos'=>['video','thumbnail']] as $table=>$columns) {
                if (Schema::hasTable($table)) $collect(DB::table($table)->where('user_id',$id), $columns);
            }
            if (Schema::hasTable('verification_request')) $collect(DB::table('verification_request')->where('user_id',$id), ['document','selfie'], 'local');
            $posts = Schema::hasTable('posts') ? DB::table('posts')->where('user_id',$id)->pluck('id') : collect();
            if (Schema::hasTable('post_contents')) {
                $collect(DB::table('post_contents')->whereIn('post_id',$posts), ['content','thumbnail']);
                DB::table('post_contents')->whereIn('post_id',$posts)->delete();
            }
            $videos = Schema::hasTable('short_videos') ? DB::table('short_videos')->where('user_id',$id)->pluck('id') : collect();
            foreach (['short_video_likes','short_video_views'] as $table) if (Schema::hasTable($table)) DB::table($table)->where('user_id',$id)->orWhereIn('short_video_id',$videos)->delete();
            foreach (['likes'=>'likes_count','comments'=>'comments_count'] as $table=>$counter) if (Schema::hasTable($table)) {
                foreach (DB::table($table)->where('user_id',$id)->whereNotIn('post_id',$posts)->selectRaw('post_id, COUNT(*) AS total')->groupBy('post_id')->get() as $count) {
                    DB::table('posts')->where('id',$count->post_id)->update([$counter=>DB::raw('GREATEST(0, '.$counter.' - '.(int)$count->total.')')]);
                }
                DB::table($table)->where('user_id',$id)->orWhereIn('post_id',$posts)->delete();
            }
            if (Schema::hasTable('reports')) DB::table('reports')->where('user_id',$id)->orWhereIn('post_id',$posts)->delete();
            if (Schema::hasTable('following_lists')) {
                foreach (DB::table('following_lists')->where('my_user_id',$id)->get() as $row) DB::table('users')->where('id',$row->user_id)->where('followers','>',0)->decrement('followers');
                foreach (DB::table('following_lists')->where('user_id',$id)->get() as $row) DB::table('users')->where('id',$row->my_user_id)->where('following','>',0)->decrement('following');
                DB::table('following_lists')->where('user_id',$id)->orWhere('my_user_id',$id)->delete();
            }
            if (Schema::hasTable('messages')) {
                $collect(DB::table('messages')->where('sender_id',$id), ['media'], 'local');
                // Other participants retain a tombstone, without the deleted sender's body or media.
                DB::table('messages')->where('sender_id',$id)->update(['body'=>null,'media'=>null,'is_deleted'=>1]);
            }
            if (Schema::hasTable('conversations')) DB::table('conversations')->where('user_a',$id)->orWhere('user_b',$id)->update(['last_message'=>null,'blocked_by_a'=>true,'blocked_by_b'=>true]);
            if (Schema::hasTable('premium_content')) {
                $content = DB::table('premium_content')->where('creator_id',$id);
                $collect(clone $content, ['media_path'], 'local');
                if (Schema::hasTable('content_unlocks')) DB::table('content_unlocks')->where('user_id',$id)->orWhereIn('content_id',(clone $content)->select('id'))->delete();
                $content->delete();
            }
            // Reservations are not cash earnings. Release active inventory and withdraw owned listings.
            if (Schema::hasTable('place_listings')) {
                $listings = DB::table('place_listings')->where('owner_id',$id)->pluck('id');
                if (Schema::hasTable('place_reservations')) DB::table('place_reservations')->where(fn($q)=>$q->where('user_id',$id)->orWhereIn('listing_id',$listings))->whereIn('status',['requested','confirmed'])->update(['status'=>'cancelled','updated_at'=>now()]);
                DB::table('place_listings')->whereIn('id',$listings)->update(['published'=>false,'status'=>'rejected','owner_id'=>null]);
            }
            if(Schema::hasColumn('experiences','owner_id'))DB::table('experiences')->where('owner_id',$id)->update(['published'=>false,'review_status'=>'rejected','owner_id'=>null]);
            foreach (['images','stories','posts','short_videos','live_application','live_history','verification_request','experience_tickets','premium_usage','earner_approval_deliveries','earner_service_events','earner_accounts','earner_services','user_activity_days'] as $table) if (Schema::hasTable($table)) DB::table($table)->where('user_id',$id)->delete();
            foreach (['like_profiles'=>['my_user_id','user_id'],'swipe_actions'=>['user_id','target_id'],'user_notification'=>['user_id','my_user_id']] as $table=>$columns) if (Schema::hasTable($table)) DB::table($table)->where($columns[0],$id)->orWhere($columns[1],$id)->delete();
            if (Schema::hasTable('discovery_suppressions')) {
                DB::table('discovery_suppressions')->where('user_id',$id)->orWhere('target_id',$id)->delete();
            }
            if (Schema::hasTable('discovery_grants')) {
                DB::table('discovery_grants')->where('target_id',$id)->orWhereIn('batch_id',
                    DB::table('discovery_batches')->select('id')->where('user_id',$id))->delete();
            }
            if (Schema::hasTable('discovery_batches')) DB::table('discovery_batches')->where('user_id',$id)->delete();
            if (Schema::hasTable('personal_access_tokens')) DB::table('personal_access_tokens')->where('tokenable_id',$id)->whereIn('tokenable_type',[Users::class,\App\Models\User::class])->delete();
            // Financial receipts/ledger and withdrawal liabilities are retained for reconciliation.
            $sharedProvider = $user->firebase_uid && Users::where('id','!=',$id)->where('firebase_uid',$user->firebase_uid)->exists();
            DB::table('account_cleanup_tasks')->insert(['id'=>(string)Str::uuid(),'user_id'=>$id,'files'=>json_encode($files),'identity_hash'=>hash('sha256',(string)(!$sharedProvider && $user->firebase_uid ? $user->firebase_uid : $user->identity)),'firebase_uid'=>$sharedProvider?null:$user->firebase_uid,'created_at'=>now(),'updated_at'=>now()]);
            $user->delete();
        }, 3);
        try { self::clean($id); } catch (\Throwable $e) { report($e); } // The scheduled worker retries failures.
    }

    public static function clean(?int $userId = null): int
    {
        $upgraded = Schema::hasColumn('account_cleanup_tasks', 'review_at');
        $tasks = DB::table('account_cleanup_tasks')->whereNull('completed_at');
        if ($upgraded) {
            $tasks->whereNull('review_at')
                ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()));
        } else {
            // Previous schema has no review or lease columns. Bound attempts and use the update time for spacing.
            $tasks->where('attempts','<',8)->where(fn ($q) => $q->where('attempts',0)
                ->orWhereNull('updated_at')->orWhere('updated_at','<=',now()->subMinutes(15)));
        }
        if ($userId !== null) $tasks->where('user_id', $userId);
        $done = 0;
        foreach ($tasks->orderBy('created_at')->limit(50)->get() as $task) {
            // Claim a lease before I/O. A crashed worker leaves a recoverable task.
            $claim = DB::table('account_cleanup_tasks')->where('id', $task->id)
                ->whereNull('completed_at')->where('attempts', $task->attempts);
            if ($upgraded) $claim->whereNull('review_at');
            if ($task->attempts >= 8) {
                $claim->update(['review_at' => now(), 'failure_code' => 'attempt_limit']);
                continue;
            }
            $attempt = $task->attempts + 1;
            $lease = ['attempts'=>$attempt, 'updated_at'=>now()];
            if ($upgraded) $lease['next_attempt_at'] = now()->addMinutes(15);
            if (!$claim->update($lease)) continue;
            $failure = null;
            $review = false;
            $remaining = [];
            $uid = $task->firebase_uid;
            $files = json_decode($task->files, true, 512, JSON_THROW_ON_ERROR);
            foreach ($files as $file) {
                $path = $file['path']; $disk = $file['disk'];
                // Legacy external URLs are never local paths.
                if (!in_array($disk, ['public', 'local'], true) || str_contains($path, '..') || str_contains($path, '\\') || str_starts_with($path, '/') || str_contains($path, ':')) continue;
                try {
                    $storage = Storage::disk($disk);
                    $root = realpath($storage->path(''));
                    $target = realpath($storage->path($path));
                    if ($target !== false && (!$root || !str_starts_with($target, $root.DIRECTORY_SEPARATOR))) {
                        throw new CleanupReviewRequired('media_path_review');
                    }
                    if ($storage->exists($path) && !$storage->delete($path)) throw new \RuntimeException();
                } catch (\Throwable $e) {
                    $remaining[] = $file;
                    $failure = 'media_unavailable';
                    if ($e instanceof CleanupReviewRequired) {
                        $review = true;
                        $failure = $e->getMessage();
                    }
                }
            }

            if ($uid) {
                try {
                    if (!$task->identity_hash || !hash_equals($task->identity_hash, hash('sha256', $uid))
                        || DB::table('users')->where('firebase_uid', $uid)->exists()) {
                        throw new CleanupReviewRequired('identity_review');
                    }
                    app(FirebaseAccounts::class)->delete($uid);
                    $uid = null;
                } catch (CleanupReviewRequired $e) {
                    $failure = $e->getMessage();
                    $review = true;
                } catch (\Throwable $e) {
                    $failure = 'firebase_unavailable';
                }
            }
            $review = $review || ($failure && $attempt >= 8);
            $retry = $failure && !$review;
            $fields = [
                'files' => json_encode($remaining, JSON_THROW_ON_ERROR), 'firebase_uid' => $uid,
                'completed_at' => $failure ? null : now(), 'updated_at' => now(),
            ];
            if ($upgraded) {
                $fields += [
                    'failure_code' => $failure, 'review_at' => $review ? now() : null,
                    'next_attempt_at' => $retry ? now()->addSeconds(min(21600, 300 * 2 ** ($attempt - 1)) + random_int(0, 60)) : null,
                ];
            }
            $updated = DB::table('account_cleanup_tasks')->where('id', $task->id)->where('attempts', $attempt)->update($fields);
            if ($updated && !$failure) $done++;
            if ($updated && $review) \Log::error('Account cleanup needs review', ['reason' => $failure, 'attempts' => $attempt]);
        }
        return $done;
    }
}
