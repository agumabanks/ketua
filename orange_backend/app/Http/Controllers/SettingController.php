<?php

namespace App\Http\Controllers;

use App\Classes\AgoraDynamicKey\RtcTokenBuilder;
use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\AppData;
use App\Models\Gifts;
use App\Models\GlobalFunction;
use App\Models\Interest;
use App\Models\Language;
use App\Models\OnboardingScreen;
use App\Models\Post;
use App\Models\RelationshipGoal;
use App\Models\Religion;
use App\Models\Users;
use App\Services\AdminMfa;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

require_once __DIR__ . '/../../Class/AgoraDynamicKey/RtcTokenBuilder.php';

class SettingController extends Controller
{

   function generateAgoraToken(Request $request)
   {
      if (!auth('app_users')->user()) return response()->json(['status'=>false, 'message'=>'Unauthenticated.'], 401);
      if (!config('ketua.live_enabled')) return response()->json(['status'=>false, 'message'=>'Live streaming is not available yet.'], 503);
      $rules = [
         'channelName' => 'required|string|max:64|regex:/^[A-Za-z0-9_.@-]+$/'
      ];
      $validator = Validator::make($request->all(), $rules);
      if ($validator->fails()) {
         $messages = $validator->errors()->all();
         $msg = $messages[0];
         return response()->json(['status' => false, 'message' => $msg]);
      }
      $appID = config('ketua.agora_app_id');
      $appCertificate = config('ketua.agora_app_certificate');
      if (!is_string($appID) || !is_string($appCertificate) || !preg_match('/^[a-fA-F0-9]{32}$/', $appID) || !preg_match('/^[a-fA-F0-9]{32}$/', $appCertificate)) {
         return response()->json(['status'=>false, 'message'=>'Live streaming is not configured.'], 503);
      }
      $host=auth('app_users')->user();
      if ((int)$host->can_go_live!==2 || !$host->dob || \Carbon\Carbon::parse($host->dob)->age<18 || !hash_equals((string)$host->identity,(string)$request->channelName)) {
         return response()->json(['status'=>false,'message'=>'Only an approved adult host may broadcast on their own channel.'],403);
      }
      $channelName = $request->channelName;
      $role = RtcTokenBuilder::RolePublisher;
      $expireTimeInSeconds = 7200;
      $currentTimestamp = now()->getTimestamp();
      $privilegeExpiredTs = $currentTimestamp + $expireTimeInSeconds;
      $token = RtcTokenBuilder::buildTokenWithUid($appID, $appCertificate, $channelName, 0, $role, $privilegeExpiredTs);

      return json_encode(['status' => true, 'message' => "generated successfully", 'token' => $token]);
   }

   function changeFromDatingAppToLivestreamApp(Request $request, $value)
   {
      return $this->updateFeatureToggle($request, 'is_dating', $value);
   }

   function changeFromSocialMedia(Request $request, $value)
   {
      return $this->updateFeatureToggle($request, 'is_social_media', $value);
   }

   function includeFakeUserInMatching(Request $request, $value)
   {
      return $this->updateFeatureToggle($request, 'include_fake_user_in_matching', $value);
   }

   private function updateFeatureToggle(Request $request, string $column, $value)
   {
      abort_unless(in_array((int) $value, [0, 1], true), 422, 'Invalid feature state.');
      abort_unless(AdminMfa::verified($request), 403, 'Fresh administrator MFA is required for feature changes.');
      $reason = $request->validate(['reason' => 'required|string|min:5|max:255'])['reason'];
      $change = DB::transaction(function () use ($column, $value, $reason) {
         $setting = AppData::whereKey(1)->lockForUpdate()->firstOrFail();
         $old = (int) ($setting->{$column} ?? 0);
         $new = (int) $value;
         if ($old === $new) return false;
         $setting->{$column} = $new;
         $setting->save();
         AdminActivityLog::record('setting.feature.update', 'appdata', $setting->id, json_encode([
            'field' => $column, 'from' => $old, 'to' => $new, 'reason' => $reason,
         ], JSON_THROW_ON_ERROR));
         return true;
      });
      return response()->json(['status' => true, 'message' => $change ? __('app.Updatesuccessful') : 'No change was needed.']);
   }

   function updateGift(Request $request)
   {
      $v=$request->validate(['id'=>'required|integer|exists:gifts,id','name'=>'required|string|max:80','coin_price'=>'required|integer|min:1|max:1000000','image'=>'nullable|image|mimes:png,jpg,jpeg,gif,webp|max:5120']);
      $image=$request->hasFile('image') ? GlobalFunction::saveFileAndGivePath($request->file('image'), ['png','jpg','jpeg','gif','webp'], 5*1024*1024) : null;
      $old=DB::transaction(function()use($v,$image){$gift=Gifts::where('id',$v['id'])->lockForUpdate()->firstOrFail();$old=$gift->image;$gift->name=$v['name'];$gift->coin_price=$v['coin_price'];if($image)$gift->image=$image;$gift->save();return $old;});
      if($image && $old)GlobalFunction::deleteFile($old);
      AdminActivityLog::record('gift.update', 'gift', $v['id'], 'Updated gift "'.$v['name'].'"');
      return response()->json(['status'=>true,'message'=>'Gift updated successfully.']);
   }

   function addGift(Request $request)
   {
      $v=$request->validate(['name'=>'required|string|max:80','coin_price'=>'required|integer|min:1|max:1000000','image'=>'required|image|mimes:png,jpg,jpeg,gif,webp|max:5120']);
      $gift=new Gifts();$gift->name=$v['name'];$gift->coin_price=$v['coin_price'];$gift->image=GlobalFunction::saveFileAndGivePath($request->file('image'), ['png','jpg','jpeg','gif','webp'], 5*1024*1024);$gift->save();
      AdminActivityLog::record('gift.create', 'gift', $gift->id, 'Created gift "'.$gift->name.'"');
      return response()->json(['status'=>true,'message'=>'Gift added successfully.','data'=>$gift]);
   }

   function deleteGift(Request $request)
   {
      $request->validate(['gift_id'=>'required|integer|exists:gifts,id']);
      $gift = Gifts::where('id', $request->gift_id)->firstOrFail();
      $giftName = $gift->name;
      $giftId = $gift->id;
      GlobalFunction::deleteFile($gift->image);
      $gift->delete();

      AdminActivityLog::record('gift.delete', 'gift', $giftId, 'Deleted gift "'.$giftName.'"');

      return response()->json([
         'status' => true,
         'message' => 'Gift Delete Successfully.',
      ]);
   }

   function fetchAllGifts(Request $request)
   {
      $totalData =  Gifts::count();
      $rows = Gifts::orderBy('id', 'DESC')->get();

      $result = $rows;

      $columns = array(
         0 => 'id',
         1 => 'price'
      );

      $limit = $request->input('length');
      $start = $request->input('start');
      $order = $columns[$request->input('order.0.column')];
      $dir = $request->input('order.0.dir');
      $totalData = Gifts::count();
      $totalFiltered = $totalData;
      if (empty($request->input('search.value'))) {
         $result = Gifts::offset($start)
            ->limit($limit)
            ->orderBy($order, $dir)
            ->get();
      } else {
         $search = $request->input('search.value');
         $result =  Gifts::Where('price', 'LIKE', "%{$search}%")
            ->offset($start)
            ->limit($limit)
            ->orderBy($order, $dir)
            ->get();
         $totalFiltered = Gifts::where('price', 'LIKE', "%{$search}%")
            ->count();
      }
      $data = array();
      foreach ($result as $item) {

         $image = '<img src="public/storage/' . e($item->image) . '" width="50" height="50"><br>' . e($item->name ?? 'Gift');
         $imgUrl = e(env('image') . $item->image);

         $action = '<a data-name="' . e($item->name ?? 'Gift') . '" data-img="' . $imgUrl . '" 
                     data-price="' . $item->coin_price . '"
                     rel="' . $item->id . '" 
                     class="btn btn-success edit text-white mr-2">
                     Edit
                     </a>
                     <a rel="' . $item->id . '"
                     class="btn btn-danger delete text-white">
                     Delete
                     </a>';

         $data[] = array(
            $image,
            $item->coin_price,
            $action
         );
      }
      $json_data = array(
         "draw"            => intval($request->input('draw')),
         "recordsTotal"    => intval($totalData),
         "recordsFiltered" => $totalFiltered,
         "data"            => $data
      );
      echo json_encode($json_data);
      exit();
   }

   function gifts()
   {
      return view('gifts');
   }

   function setting()
   {
      $appdata = AppData::first();

      $packageName = '';
      $sha256 = '';
      $iosAppId = '';
      $iosPackageName = '';
      $iosTeamId = '';

      // --------------------
      // Android assetlinks.json
      // --------------------
      $assetFilePath = public_path('asset/assetlinks.json');
      if (File::exists($assetFilePath)) {
         $jsonContent = File::get($assetFilePath);
         $data = json_decode($jsonContent, true);

         if (!empty($data) && isset($data[0]['target'])) {
            $packageName = $data[0]['target']['package_name'] ?? '';
            $sha256 = isset($data[0]['target']['sha256_cert_fingerprints'])
               ? implode(',', $data[0]['target']['sha256_cert_fingerprints'])
               : '';
         }
      }

      // --------------------
      // iOS apple-app-site-association
      // --------------------
      $aasaFilePath = public_path('asset/apple-app-site-association');
      if (File::exists($aasaFilePath)) {
         $jsonContent = File::get($aasaFilePath);
         $data = json_decode($jsonContent, true);

         if (!empty($data) && isset($data['applinks']['details'][0]['appIDs'][0])) {
            $appId = $data['applinks']['details'][0]['appIDs'][0];
            $iosAppId = $appId;

            $parts = explode('.', $appId, 2);
            if (count($parts) === 2) {
               $iosTeamId = $parts[0];
               $iosPackageName = $parts[1];
            }
         }
      }

      $controlDefinitions = \App\Services\SystemControl::DEFINITIONS;
      $controls = \App\Services\SystemControl::all();
      $controlHealth = \App\Services\SystemControl::snapshot();
      $recentControlAudit = \Illuminate\Support\Facades\Schema::hasTable('admin_activity_logs')
         ? DB::table('admin_activity_logs')->whereIn('action', ['system_control.update', 'setting.update'])
            ->orderByDesc('id')->limit(12)->get() : collect();
      return view('setting', compact(
         'appdata', 'packageName', 'sha256', 'iosAppId', 'iosPackageName', 'iosTeamId',
         'controlDefinitions', 'controls', 'controlHealth', 'recentControlAudit'
      ));
   }

   function updateAppdata(Request $request)
   {
      $setting = AppData::first();

      if ($setting == null) {
         return response()->json([
            'status' => false,
            'message' => 'Setting Not Found',
         ]);
      }

      // K23: validate the numeric economy/limit fields before they are saved.
      // These values are read live by the mobile app (coin prices, rates,
      // thresholds, post limits); a non-numeric or negative value here corrupts
      // the in-app economy. Validate only the keys actually present so partial
      // updates still work.
      $numericRules = [
         'app_name' => 'string|max:80',
         'currency' => ['string','size:3','regex:/^[A-Z]{3}$/'],
         'admob_int_ios' => 'nullable|string|max:500',
         'admob_banner_ios' => 'nullable|string|max:500',
         'admob_int' => 'nullable|string|max:500',
         'admob_banner' => 'nullable|string|max:500',
         'app_store_download_link' => 'nullable|url:https|max:500',
         'play_store_download_link' => 'nullable|url:https|max:500',
         'uri_scheme' => 'nullable|string|max:64|regex:/^[a-z][a-z0-9+.-]*$/',
         'is_dating' => 'boolean',
         'is_social_media' => 'boolean',
         'include_fake_user_in_matching' => 'boolean',
         'sms_otp_enabled' => 'boolean',
         'min_threshold' => 'integer|min:0',
         'min_user_live' => 'integer|min:0',
         'max_minute_live' => 'integer|min:0',
         'message_price' => 'integer|min:0',
         'new_user_free_coins' => 'integer|min:0',
         'reverse_swipe_price' => 'integer|min:0',
         'coin_rate' => 'integer|min:1',
         'star_price' => 'integer|min:0',
         'boost_price' => 'integer|min:0',
         'milestone_days' => 'integer|min:1',
         'live_watching_price' => 'integer|min:0',
         'post_description_limit' => 'integer|min:1',
         'post_upload_image_limit' => 'integer|min:1|max:20',
         'stream_and_gift_commission' => 'integer|min:0|max:100',
      ];
      $request->validate(['reason' => 'sometimes|string|min:5|max:255']);
      $before = $setting->only(array_keys($numericRules));
      $present = array_intersect_key($numericRules, $request->all());
      if (!empty($present)) {
         $v = Validator::make($request->only(array_keys($present)), $present);
         if ($v->fails()) {
            return response()->json(['status' => false, 'message' => $v->errors()->first()], 422);
         }
      }

      if ($request->has('app_name')) {
         $setting->app_name = $request->app_name;
         $request->session()->put('app_name', $setting['app_name']);
      }
      if ($request->has('currency')) {
         $setting->currency = $request->currency;
      }
      if ($request->has('min_threshold')) {
         $setting->min_threshold = $request->min_threshold;
      }
      if ($request->has('min_user_live')) {
         $setting->min_user_live = $request->min_user_live;
      }
      if ($request->has('max_minute_live')) {
         $setting->max_minute_live = $request->max_minute_live;
      }
      if ($request->has('message_price')) {
         $setting->message_price = $request->message_price;
      }
      if ($request->has('new_user_free_coins')) {
         $setting->new_user_free_coins = $request->new_user_free_coins;
      }
      if ($request->has('reverse_swipe_price')) {
         $setting->reverse_swipe_price = $request->reverse_swipe_price;
      }
      if ($request->has('coin_rate')) {
         $setting->coin_rate = $request->coin_rate;
      }
      if ($request->has('admob_int_ios')) {
         $setting->admob_int_ios = $request->admob_int_ios;
      }
      if ($request->has('admob_banner_ios')) {
         $setting->admob_banner_ios = $request->admob_banner_ios;
      }
      if ($request->has('admob_int')) {
         $setting->admob_int = $request->admob_int;
      }
      if ($request->has('admob_banner')) {
         $setting->admob_banner = $request->admob_banner;
      }
      if ($request->has('live_watching_price')) {
         $setting->live_watching_price = $request->live_watching_price;
      }
      if ($request->has('post_description_limit')) {
         $setting->post_description_limit = $request->post_description_limit;
      }
      if ($request->has('post_upload_image_limit')) {
         $setting->post_upload_image_limit = $request->post_upload_image_limit;
      }
      if ($request->has('stream_and_gift_commission')) {
         $setting->stream_and_gift_commission = $request->stream_and_gift_commission;
      }
      if ($request->has('app_store_download_link')) {
         $setting->app_store_download_link = $request->app_store_download_link;
      }
      if ($request->has('play_store_download_link')) {
         $setting->play_store_download_link = $request->play_store_download_link;
      }
      if ($request->has('uri_scheme')) {
         $setting->uri_scheme = $request->uri_scheme;
      }
      if ($request->has('sms_otp_enabled')) $setting->sms_otp_enabled = $request->boolean('sms_otp_enabled');
      foreach (['is_dating', 'is_social_media', 'include_fake_user_in_matching'] as $feature) {
         if ($request->has($feature)) $setting->{$feature} = $request->boolean($feature);
      }
      $setting->save();

      $changed = [];
      foreach (array_keys($numericRules) as $key) {
         if (array_key_exists($key, $before) && (string) ($before[$key] ?? '') !== (string) ($setting->{$key} ?? '')) {
            $changed[$key] = ['from' => $before[$key], 'to' => $setting->{$key}];
         }
      }
      AdminActivityLog::record('setting.update', 'appdata', $setting->id, json_encode([
         'changed' => $changed, 'reason' => $request->input('reason', 'settings panel update'),
      ], JSON_THROW_ON_ERROR));

      return response()->json([
         'status' => true,
         'message' => __('app.Updatesuccessful'),
      ]);
   }

   public function androidDeepLinking(Request $request)
   {
      abort_unless(AdminMfa::verified($request), 403, 'Fresh administrator MFA is required for link changes.');
      $request->validate([
         'sha_256' => 'required|array',
         'sha_256.*' => ['required','string','regex:/^[A-Fa-f0-9]{64}$/'],
         'package_name' => ['required','string','max:200','regex:/^[A-Za-z][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)+$/'],
         'reason' => 'required|string|min:5|max:255',
      ]);

      $filePath = public_path('asset/assetlinks.json');

      // Convert all values to uppercase
      $shaArray = array_map(function ($val) {
         return strtoupper(trim($val));
      }, $request->sha_256);

      // Build new JSON structure (overwrite everything)
      $data = [
         [
            "relation" => ["delegate_permission/common.handle_all_urls"],
            "target" => [
               "namespace" => "android_app",
               "package_name" => $request->package_name,
               "sha256_cert_fingerprints" => $shaArray,
            ]
         ]
      ];

      // Save file (pretty JSON)
      $this->atomicPublicJson($filePath, $data);
      AdminActivityLog::record('setting.android-links.update', 'file', 'assetlinks.json', json_encode(['package_name' => $request->package_name, 'fingerprints' => count($shaArray), 'reason' => $request->reason], JSON_THROW_ON_ERROR));

      return response()->json([
         'status' => true,
         'message' => 'assetlinks.json file replaced successfully',
         'data' => $data,
      ]);
   }

   public function iOSDeepLinking(Request $request)
   {
       abort_unless(AdminMfa::verified($request), 403, 'Fresh administrator MFA is required for link changes.');
       $validator = Validator::make($request->all(), [
           'team_id' => ['required','string','regex:/^[A-Z0-9]{6,12}$/i'],
           'package_name' => ['required','string','max:200','regex:/^[A-Za-z0-9.-]+$/'],
           'reason' => 'required|string|min:5|max:255',
       ]);

       if ($validator->fails()) {
           return response()->json([
               'status' => false,
               'message' => $validator->errors()->first(),
           ]);
       }

       $teamId = strtoupper(trim($request->team_id)); // Ensure uppercase
       $packageName = trim($request->package_name);

       // Build AppID
       $appId = $teamId . '.' . $packageName;

       // Construct AASA structure
       $aasaData = [
           "applinks" => [
               "apps" => [],
               "details" => [
                   [
                       "appIDs" => [$appId],
                       "components" => [
                           [
                               "/" => "*",
                               "?" => ["\$web_only" => "true"],
                               "exclude" => true,
                               "comment" => "Exclude web_only links"
                           ],
                           [
                               "/" => "*",
                               "?" => ["%24web_only" => "true"],
                               "exclude" => true,
                               "comment" => "Exclude encoded web_only links"
                           ],
                           [
                               "/" => "/e/*",
                               "exclude" => true,
                               "comment" => "Exclude /e/* paths"
                           ],
                           [
                               "/" => "*",
                               "comment" => "Allow all other paths"
                           ],
                           [
                               "/" => "/",
                               "comment" => "Allow root path"
                           ]
                       ]
                   ]
               ]
           ],
           "webcredentials" => [
               "apps" => [$appId]
           ]
       ];

       // Save to root public folder (no extension for iOS)
       $filePath = public_path('asset/apple-app-site-association');
       $this->atomicPublicJson($filePath, $aasaData);
       AdminActivityLog::record('setting.ios-links.update', 'file', 'apple-app-site-association', json_encode(['app_id' => $appId, 'reason' => $request->reason], JSON_THROW_ON_ERROR));

       return response()->json([
           'status' => true,
           'message' => 'iOS Deep Linking settings saved successfully.',
       ]);
   }

   private function atomicPublicJson(string $path, array $data): void
   {
      $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
      $tmp = tempnam(dirname($path), '.ketua-link-');
      if ($tmp === false || file_put_contents($tmp, $json, LOCK_EX) === false) throw new \RuntimeException('Unable to write link configuration.');
      @chmod($tmp, 0644);
      if (!rename($tmp, $path)) { @unlink($tmp); throw new \RuntimeException('Unable to publish link configuration.'); }
   }

   function getSettingData(Request $req)
   {
      $data['appdata'] = DB::table('appdata')->first();
      if ($data['appdata']) $data['appdata']->live_enabled = (bool)config('ketua.live_enabled') && (bool)config('ketua.agora_app_id') && (bool)config('ketua.agora_app_certificate');
      $data['gifts'] = Gifts::all();
      $data['interests'] = Interest::orderByDesc('id')->get();
      $data['relationship_goals'] = RelationshipGoal::orderByDesc('id')->get();
      $data['religions'] = Religion::orderByDesc('id')->get();
      $data['language'] = Language::orderByDesc('id')->get();
      $data['onboarding_screen'] = OnboardingScreen::get();
      $data['system'] = [
         'support_banner' => \App\Services\SystemControl::get('support_banner', ''),
         'maintenance_mode' => \App\Services\SystemControl::enabled('maintenance_mode'),
         'read_only_mode' => \App\Services\SystemControl::enabled('read_only_mode'),
         'new_registrations_enabled' => \App\Services\SystemControl::get('new_registrations_enabled', true),
         'new_topups_enabled' => \App\Services\SystemControl::get('new_topups_enabled', true),
         'discovery_replay_enabled' => \App\Services\SystemControl::enabled('discovery_replay_enabled'),
      ];

      return response()->json([
         'status' => true,
         'message' => __('app.fetchSuccessful'),
         'data' => $data
      ]);
   }

   public function storeFileGivePath(Request $request)
   {
      return response()->json(['status'=>false,'code'=>'upgrade_required','message'=>'Update KETUA to send private chat attachments. Public chat uploads are no longer accepted.'],426);
   }

   // fetchChartData
   function fetchChartData(Request $request)
   {
      $month = $request->month;
      $year = $request->year;

      $startDate = Carbon::create($year, $month, 1);
      $endDate = Carbon::create($year, $month, 1)->endOfMonth();
      $dates = collect();

      $datesWithCount = [];
      for ($date = $startDate; $date->lte($endDate); $date->addDay()) {
         $formattedDate = $date->format('Y-m-d');
         $dates->push($formattedDate);

         $usersCount = Users::whereDate('created_at', $date)->count();
         $postsCount = Post::whereDate('created_at', $date)->count();

         $datesWithCount[] = [
            'date' => $formattedDate,
            'usersCount' => $usersCount,
            'postsCount' => $postsCount,
         ];
      }
      return GlobalFunction::sendDataResponse(true, 'Users fetched successfully.', $datesWithCount);
   }

   public function changePassword(Request $request)
   {
      $validator = Validator::make($request->all(), [
         'user_password' => 'required|string',
         'new_password' => 'required|string|min:8|confirmed', // requires new_password_confirmation
      ]);

      if ($validator->fails()) {
         return GlobalFunction::sendSimpleResponse(false, $validator->errors()->first());
      }

      $admin = Admin::where('user_name', \Illuminate\Support\Facades\Session::get('user_name'))->first()
         ?? Admin::where('user_type', 1)->first();
      if (!$admin) {
         return GlobalFunction::sendSimpleResponse(false, 'Admin not found.');
      }

      // K22: verify with the dual-mode helper (bcrypt OR legacy Crypt), then
      // ALWAYS store the new password as a bcrypt hash. The previous version
      // used Crypt::decrypt to check and Crypt::encrypt to store, which both
      // failed on bcrypt hashes and silently downgraded the password back to
      // a reversible blob.
      $stored = $admin->user_password;
      $ok = false;
      if (is_string($stored) && str_starts_with($stored, '$2y$')) {
         $ok = \Illuminate\Support\Facades\Hash::check($request->user_password, $stored);
      } else {
         try {
            $ok = hash_equals((string) \Illuminate\Support\Facades\Crypt::decrypt($stored), (string) $request->user_password);
         } catch (\Throwable $e) {
            $ok = false;
         }
      }
      if (!$ok) {
         return GlobalFunction::sendSimpleResponse(false, 'Old password does not match.');
      }

      $admin->user_password = \Illuminate\Support\Facades\Hash::make($request->new_password);
      $admin->save();

      AdminActivityLog::record('admin.password', 'admin', $admin->id, 'Admin changed own password');

      return GlobalFunction::sendSimpleResponse(true, 'Password changed successfully.');
   }
}
