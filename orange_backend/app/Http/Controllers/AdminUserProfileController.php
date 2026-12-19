<?php

namespace App\Http\Controllers;

use App\Models\{Users, Images, Interest, RelationshipGoal, Language, Religion, GlobalFunction};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Hash, Schema};
use Illuminate\Validation\{Rule, ValidationException};

class AdminUserProfileController extends Controller
{
    private const FIELDS = [
        'name', 'email', 'identity', 'phone_number', 'fullname', 'username', 'dob', 'gender', 'bio', 'about',
        'country', 'state', 'city', 'lattitude', 'longitude', 'location_accuracy_m',
        'instagram', 'facebook', 'youtube', 'gender_preferred', 'age_preferred_min',
        'age_preferred_max', 'distance_preference', 'relationship_goal_id', 'religion_key',
        'language_keys', 'interests', 'app_language', 'blocked_users', 'hidden_user_ids',
        'is_block', 'is_fake', 'is_verified', 'can_go_live', 'is_notification',
        'is_video_call', 'show_on_map', 'anonymous',
    ];

    public static function revision(Users $user): string
    {
        return hash_hmac('sha256', json_encode([
            $user->only(array_merge(self::FIELDS, ['password'])),
            $user->images->map(fn ($photo) => [$photo->id, $photo->image, $photo->sort_order])->all(),
        ]), config('app.key'));
    }

    public function edit(int $id)
    {
        $user = Users::with('images')->findOrFail($id);
        return view('editUser', [
            'data' => $user, 'revision' => self::revision($user),
            'interests' => Interest::orderBy('title')->get(),
            'goals' => RelationshipGoal::orderBy('title')->get(),
            'languages' => Language::orderBy('title')->get(),
            'religions' => Religion::orderBy('title')->get(),
        ]);
    }

    public function show(int $id)
    {
        $user = Users::with('images')->findOrFail($id);
        $rows = function (string $table, string $column = 'user_id') use ($id) {
            return Schema::hasTable($table) ? DB::table($table)->where($column, $id) : null;
        };
        $posts = Schema::hasTable('posts')
            ? \App\Models\Post::with('content')->where('user_id', $id)->orderByDesc('id')->paginate(10, ['*'], 'posts_page')->withQueryString()
            : null;
        $stories = Schema::hasTable('stories')
            ? \App\Models\Story::where('user_id', $id)->where('created_at', '>=', now()->subDay())->orderByDesc('id')->get()
            : collect();
        return view('viewuser', [
            'data' => $user,
            'interestTitles' => Interest::whereIn('id', \App\Services\ProfileVisibility::ids($user->interests))->pluck('title'),
            'matchedRelationshipGoal' => $user->relationship_goal_id ? RelationshipGoal::find($user->relationship_goal_id) : null,
            'posts' => $posts, 'stories' => $stories,
            'followersCount' => $rows('following_lists')?->count() ?? 0,
            'followingCount' => $rows('following_lists', 'my_user_id')?->count() ?? 0,
            'wallets' => $rows('cash_wallets')?->get() ?? collect(),
            'currencies' => Schema::hasTable('currencies') ? DB::table('currencies')->get()->keyBy('code') : collect(),
            'earningAccount' => $rows('earner_accounts')?->first(),
            'earnerServices' => $rows('earner_services')?->get() ?? collect(),
            'orders' => $rows('commerce_orders')?->orderByDesc('created_at')->limit(10)->get() ?? collect(),
            'reservations' => $rows('place_reservations')?->orderByDesc('created_at')->limit(5)->get() ?? collect(),
            'subscriptions' => $rows('subscriptions')?->get() ?? collect(),
            'sessionCount' => Schema::hasTable('personal_access_tokens') ? DB::table('personal_access_tokens')
                ->where('tokenable_id', $id)->whereIn('tokenable_type', [Users::class, \App\Models\User::class])
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count() : 0,
        ]);
    }

    public function update(Request $request, int $id)
    {
        Users::findOrFail($id);
        $rules = [
            'profile_revision' => 'required|string|size:64',
            'fullname' => 'sometimes|required|string|max:100',
            'name' => 'sometimes|required|string|max:255',
            'username' => ['sometimes', 'nullable', 'string', 'max:50', Rule::unique('users')->ignore($id)],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users')->ignore($id)],
            'identity' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('users')->ignore($id)],
            'dob' => 'sometimes|nullable|date_format:Y-m-d|before_or_equal:'.now()->subYearsNoOverflow(18)->format('Y-m-d'),
            'gender' => 'sometimes|nullable|integer|in:1,2',
            'bio' => 'sometimes|nullable|string|max:1000',
            'about' => 'sometimes|nullable|string|max:5000',
            'lattitude' => 'sometimes|nullable|numeric|between:-90,90',
            'longitude' => 'sometimes|nullable|numeric|between:-180,180',
            'location_accuracy_m' => 'sometimes|nullable|numeric|between:0,10000',
            'gender_preferred' => 'sometimes|nullable|integer|in:1,2,3',
            'age_preferred_min' => 'sometimes|nullable|integer|between:18,100',
            'age_preferred_max' => 'sometimes|nullable|integer|between:18,100',
            'distance_preference' => 'sometimes|nullable|numeric|between:1,20000',
            'relationship_goal_id' => 'sometimes|nullable|integer|exists:relationship_goals,id',
            'religion_key' => 'sometimes|nullable|string|max:255',
            'language_keys' => 'sometimes|nullable|string|max:2000',
            'interests' => 'sometimes|nullable|string|max:2000|regex:/^\d+(,\d+)*$/',
            'interest_ids' => 'sometimes|array|max:100',
            'interest_ids.*' => 'integer|distinct|exists:interests,id',
            'languages_selected' => 'sometimes|array|max:100',
            'languages_selected.*' => 'string|distinct|exists:languages,title',
            'blocked_users' => 'sometimes|nullable|string|max:12000|regex:/^\d+(,\d+)*$/',
            'hidden_user_ids' => 'sometimes|nullable|string|max:12000|regex:/^\d+(,\d+)*$/',
            'app_language' => 'sometimes|nullable|in:en,fr,sw',
            'is_verified' => 'sometimes|integer|in:0,1,2',
            'can_go_live' => 'sometimes|integer|in:0,1,2',
            'password' => 'nullable|string|min:12|max:128|confirmed',
            'new_phone' => ['nullable', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'phone_number' => ['sometimes', 'nullable', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'photos' => 'sometimes|array|max:6',
            'photos.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'replace_photos' => 'sometimes|array|max:6',
            'replace_photos.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'delete_photos' => 'sometimes|array|max:6',
            'delete_photos.*' => 'required|integer|distinct',
            'photo_order' => 'sometimes|array|max:6',
            'photo_order.*' => 'required|integer|distinct',
        ];
        foreach (['country', 'state', 'city'] as $field) $rules[$field] = 'sometimes|nullable|string|max:100';
        foreach (['instagram', 'facebook', 'youtube'] as $field) $rules[$field] = 'sometimes|nullable|string|max:255';
        foreach (['is_block','is_fake','is_notification','is_video_call','show_on_map','anonymous'] as $field) $rules[$field] = 'sometimes|boolean';
        $values = $request->validate($rules);
        $uploadBytes = array_sum(array_map(fn ($file) => $file->getSize(), array_merge($request->file('photos', []), $request->file('replace_photos', []))));
        if ($uploadBytes > 45 * 1024 * 1024) throw ValidationException::withMessages(['photos' => 'Upload at most 45 MB of photos in one save. Save in smaller batches.']);
        if ($request->has('interest_ids')) $values['interests'] = implode(',', $values['interest_ids']);
        if ($request->has('languages_selected')) $values['language_keys'] = implode(',', $values['languages_selected']);
        if ($request->filled('new_phone')) {
            $identity = 'phone:'.hash('sha256', $values['new_phone']);
            if (Users::where('identity', $identity)->where('id', '!=', $id)->exists()) throw ValidationException::withMessages(['new_phone' => 'That phone number belongs to another account.']);
            $values['identity'] = $identity;
            $values['phone_number'] = $values['new_phone'];
        }
        $staged = [];
        $retired = [];
        try {
            DB::transaction(function () use ($request, $id, $values, &$staged, &$retired) {
                $user = Users::whereKey($id)->lockForUpdate()->firstOrFail();
                $photos = Images::where('user_id', $id)->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
                $user->setRelation('images', $photos);
                if(($user->moderation_status??'active')==='banned' && isset($values['is_block']) && !$values['is_block'])throw ValidationException::withMessages(['is_block'=>'Restore this banned account through the moderation controls before enabling access.']);
                if (array_key_exists('phone_number', $values) && $values['phone_number'] !== $user->phone_number) $user->phone_verified_at = null;
                if ($request->filled('new_phone') && (int)$user->login_type !== 4) throw ValidationException::withMessages(['new_phone' => 'Phone changes apply to phone/password accounts only.']);
                if (!hash_equals(self::revision($user), $values['profile_revision'])) {
                    throw ValidationException::withMessages(['profile_revision' => 'This profile changed after you opened it. Reload the page before saving to avoid overwriting newer changes.']);
                }
                $minimum = array_key_exists('age_preferred_min', $values) ? $values['age_preferred_min'] : $user->age_preferred_min;
                $maximum = array_key_exists('age_preferred_max', $values) ? $values['age_preferred_max'] : $user->age_preferred_max;
                if ($minimum && $maximum && $minimum > $maximum) throw ValidationException::withMessages(['age_preferred_max' => 'Maximum age must be at least the minimum age.']);
                $latitude = array_key_exists('lattitude', $values) ? $values['lattitude'] : $user->lattitude;
                $longitude = array_key_exists('longitude', $values) ? $values['longitude'] : $user->longitude;
                if (($latitude === null || $latitude === '') !== ($longitude === null || $longitude === '')) throw ValidationException::withMessages(['longitude' => 'Enter both latitude and longitude, or clear both.']);

                $deleted = array_map('intval', $values['delete_photos'] ?? []);
                $replacements = $request->file('replace_photos', []);
                $owned = $photos->pluck('id')->map(fn ($id) => (int)$id)->all();
                $ordered = array_map('intval', $values['photo_order'] ?? $owned);
                if (array_diff(array_merge($deleted, array_keys($replacements), $ordered), $owned)
                    || array_diff($owned, $ordered) || array_intersect($deleted, array_keys($replacements))) {
                    throw ValidationException::withMessages(['photos' => 'Use only this user’s photos, and do not replace a photo marked for removal.']);
                }
                $uploads = $request->file('photos', []);
                if ($photos->count() - count($deleted) + count($uploads) > 6) throw ValidationException::withMessages(['photos' => 'A profile can have up to six photos. Remove an existing photo before adding more.']);
                foreach ($photos as $photo) {
                    if (in_array((int)$photo->id, $deleted, true)) {
                        $retired[] = $photo->image;
                        $photo->delete();
                    } elseif (isset($replacements[$photo->id])) {
                        $retired[] = $photo->image;
                        $photo->image = $this->storePhoto($replacements[$photo->id], $staged);
                        $photo->save();
                    }
                }
                $rank = 0;
                foreach ($ordered as $photoId) {
                    if (in_array($photoId, $deleted, true)) continue;
                    $photo = $photos->firstWhere('id', $photoId);
                    $photo->sort_order = $rank++;
                    $photo->save();
                }
                foreach ($uploads as $file) {
                    $photo = new Images;
                    $photo->user_id = $id;
                    $photo->image = $this->storePhoto($file, $staged);
                    $photo->sort_order = $rank++;
                    $photo->save();
                }
                $credentialsChanged = $request->filled('password') || (isset($values['identity']) && $values['identity'] !== $user->identity);
                if (isset($values['identity']) && $values['identity'] !== $user->identity) {
                    $user->firebase_uid = null;
                    $user->phone_verified_at = null;
                }
                if (isset($values['email']) && $values['email'] !== $user->email) $user->email_verified_at = null;
                foreach (self::FIELDS as $field) {
                    if (array_key_exists($field, $values)) $user->$field = $values[$field];
                }
                if (array_key_exists('lattitude', $values) || array_key_exists('longitude', $values)) $user->location_updated_at = $latitude === null || $latitude === '' ? null : now();
                if ($request->filled('password')) $user->password = Hash::make($values['password']);
                if(array_key_exists('is_block',$values) && Schema::hasColumn('users','moderation_status') && $user->moderation_status!=='banned')$user->moderation_status=$user->is_block?'blocked':'active';
                $user->save();
                if ($credentialsChanged || (int)$user->is_block === 1) {
                    DB::table('personal_access_tokens')->where('tokenable_id', $id)->whereIn('tokenable_type', [Users::class, \App\Models\User::class])->delete();
                }
            });
        } catch (\Throwable $e) {
            foreach ($staged as $path) GlobalFunction::deleteFile($path);
            throw $e;
        }
        foreach (array_unique($retired) as $path) {
            // A reused image must remain available to every remaining owner.
            if (!Images::where('image', $path)->exists()) {
                try { GlobalFunction::deleteFile($path); }
                catch (\Throwable $e) { report($e); }
            }
        }
        \Illuminate\Support\Facades\Log::info('Administrator updated user profile.', [
            'user_id' => $id, 'actor' => session('user_name'),
            'fields' => array_values(array_intersect(array_keys($values), self::FIELDS)),
            'password_reset' => $request->filled('password'),
            'photos_added' => count($request->file('photos', [])),
            'photos_replaced' => count($request->file('replace_photos', [])),
            'photos_removed' => count($values['delete_photos'] ?? []),
        ]);
        return redirect()->route('editUser', $id)->with('success', 'Profile and photos saved successfully.');
    }

    private function storePhoto($file, array &$staged): string
    {
        try {
            $path = GlobalFunction::saveFileAndGivePath($file, ['jpg','jpeg','png','webp'], 10 * 1024 * 1024);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['photos' => $e->getMessage()]);
        }
        $staged[] = $path;
        return $path;
    }
}
