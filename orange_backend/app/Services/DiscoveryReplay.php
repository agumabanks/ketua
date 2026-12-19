<?php

namespace App\Services;

use App\Models\{Admin, Users};
use Illuminate\Support\Facades\{Crypt, DB, Schema};
use Illuminate\Support\Str;
use Illuminate\Contracts\Encryption\DecryptException;

final class DiscoveryReplay
{
    public static function enabled(): bool
    {
        if (config('discovery.replay_enabled') !== true) return false;
        foreach (['discovery_batches','discovery_grants','discovery_suppressions','reports','admin_activity_logs'] as $table) {
            if (!Schema::hasTable($table)) return false;
        }
        return true;
    }

    public static function canManage(): bool
    {
        $actor = (int) session('admin_id');
        return $actor > 0 && (int) session('user_type') === Admin::TYPE_ADMIN
            && session('admin_mfa_verified') === true
            && in_array((string)$actor, config('discovery.replay_admin_ids', []), true)
            && self::enabled() && Admin::whereKey($actor)->where('user_type', Admin::TYPE_ADMIN)->exists();
    }

    public static function eligibleViewer(Users $viewer): bool
    {
        if ($viewer->is_block || $viewer->discovery_banned || !$viewer->dob) return false;
        try {
            return \Illuminate\Support\Carbon::parse($viewer->dob)->startOfDay()->lte(now()->subYearsNoOverflow(18));
        } catch (\Exception $e) {
            return false;
        }
    }

    public static function latest(int $viewer): ?object
    {
        return Schema::hasTable('discovery_batches')
            ? DB::table('discovery_batches')->where('user_id', $viewer)->latest('revision')->first()
            : null;
    }

    private static function snapshot(Users $viewer): array
    {
        $deck = new DiscoveryDeck($viewer);
        $passes = $deck->candidates();
        $last = (int) DB::table('swipe_actions')->where('user_id', $viewer->id)->max('id');
        $revision = $deck->revision();
        $fingerprint = hash('sha256', json_encode([$revision, $last, $passes], JSON_THROW_ON_ERROR));
        $cooldown = $deck->batch && now()->subDay()->lt($deck->batch->created_at);
        return compact('deck', 'passes', 'last', 'fingerprint', 'cooldown');
    }

    public static function preview(Users $viewer): array
    {
        $state = self::snapshot($viewer);
        $deck = $state['deck'];
        $requestId = (string) Str::uuid();
        $token = Crypt::encryptString(json_encode([
            'id' => $requestId, 'actor' => (int) session('admin_id'), 'viewer' => (int) $viewer->id,
            'expires' => now()->addMinutes(5)->timestamp, 'snapshot' => $state['fingerprint'],
        ], JSON_THROW_ON_ERROR));
        return [
            'ordinary_count' => $deck->profiles()->count(), 'eligible_count' => count($state['passes']),
            'has_location' => DiscoveryRadius::hasLocation($viewer),
            'location_required' => $deck->locationRequired, 'cooldown' => $state['cooldown'],
            'last_reset' => $deck->batch->created_at ?? null, 'discovery_revision' => $deck->revision(),
            'request_id' => $requestId, 'preview_token' => $token,
        ];
    }

    public static function confirm(int $id, array $input): array
    {
        try {
            $token = json_decode(Crypt::decryptString($input['preview_token']), true, 16, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $e) {
            abort(409, 'Preview invalid. Refresh discovery details.');
        }
        $actor = (int) session('admin_id');
        abort_unless(($token['viewer'] ?? null) === $id && ($token['actor'] ?? null) === $actor
            && ($token['id'] ?? null) === $input['request_id'], 409, 'Preview does not match this request.');

        return DB::transaction(function () use ($id, $input, $actor, $token) {
            $viewer = Users::whereKey($id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('discovery_batches')->where('user_id', $id)->where('request_id', $input['request_id'])->first();
            if ($existing) {
                abort_unless((int)$existing->admin_id === $actor && $existing->reason === $input['reason'], 409);
                return ['discovery_revision'=>(int)$existing->revision, 'eligible_count'=>(int)$existing->eligible_count, 'request_id'=>$existing->request_id];
            }
            abort_if(!self::eligibleViewer($viewer) || now()->timestamp >= $token['expires'], 409, 'Refresh discovery details.');
            $state = self::snapshot($viewer);
            abort_if($state['cooldown'], 429, 'Only one reset per viewer per 24 hours.');
            abort_unless($state['passes'] && hash_equals($token['snapshot'], $state['fingerprint']), 409, 'Eligibility changed. Preview again.');
            $count = count($state['passes']);
            $revision = $state['deck']->revision() + 1;
            $batch = DB::table('discovery_batches')->insertGetId([
                'revision'=>$revision,
                'user_id'=>$id, 'request_id'=>$input['request_id'], 'reason'=>$input['reason'], 'admin_id'=>$actor,
                'last_swipe_id'=>$state['last'], 'eligible_count'=>$count, 'created_at'=>now(), 'expires_at'=>now()->addWeek(),
            ]);
            foreach (array_chunk($state['passes'], 250, true) as $chunk) {
                $rows = [];
                foreach ($chunk as $target => $pass) {
                    $rows[] = ['batch_id'=>$batch, 'target_id'=>$target, 'pass_id'=>$pass];
                }
                DB::table('discovery_grants')->insert($rows);
            }
            // The generic activity helper is best-effort. Here an audit failure must abort the reset.
            DB::table('admin_activity_logs')->insert([
                'admin_user'=>session('user_name'), 'action'=>'discovery.reset', 'target_type'=>'user', 'target_id'=>(string)$id,
                'description'=>json_encode(['request_id'=>$input['request_id'], 'reason'=>$input['reason'], 'batch'=>$batch, 'count'=>$count], JSON_THROW_ON_ERROR),
                'created_at'=>now(),
            ]);
            return ['discovery_revision'=>$revision, 'eligible_count'=>$count, 'request_id'=>$input['request_id']];
        }, 3);
    }
}
