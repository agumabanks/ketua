<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use App\Models\GlobalFunction;
use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Google\Client;
use Illuminate\Support\Facades\File;

class NotificationController extends Controller
{
    function pushNotificationToSingleUser(Request $request)
    {
        $credentialsFile = config('ketua.firebase_credentials_file');
        $credentialsPath = str_starts_with($credentialsFile, '/') ? $credentialsFile : base_path($credentialsFile);
        if (!file_exists($credentialsPath)) {
            return response()->json(['status' => false, 'message' => 'Firebase not configured']);
        }

        $client = new Client();
        $client->setAuthConfig($credentialsPath);
        $client->addScope('https://www.googleapis.com/auth/firebase.messaging');
        $client->fetchAccessTokenWithAssertion();
        $accessToken = $client->getAccessToken();
        $accessToken = $accessToken['access_token'];

        $contents = File::get($credentialsPath);
        $json = json_decode(json: $contents, associative: true);

        $url = 'https://fcm.googleapis.com/v1/projects/'.$json['project_id'].'/messages:send';
        // $notificationArray = array('title' => $title, 'body' => $message);

        // $device_token = $user->device_token;

        $fields = $request->json()->all();

        if (!isset($fields['message']['token']) || !isset($fields['message']['notification'])) {
            return response()->json(['status' => false, 'message' => 'Invalid notification payload']);
        }

        $headers = array(
            'Content-Type:application/json',
            'Authorization:Bearer ' . $accessToken
        );
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
        // print_r(json_encode($fields));
        $result = curl_exec($ch);
        if ($result === FALSE) {
            die('FCM Send Error: ' . curl_error($ch));
        }
        curl_close($ch);

        // return $response;
        return response()->json(['result'=> $result, 'fields'=> $fields]);
    }

    public function deviceToken(Request $request) {
        $v=$request->validate(['token'=>'required|string|min:20|max:4096']);
        $user=auth('app_users')->user();
        \App\Services\DeviceTokens::assign($user, $v['token']);
        return response()->json(['status'=>true]);
    }

    function notifications(Request $req)
    {
        return view('notifications');
    }

    function updateNotification(Request $request)
    {
        $notification = AdminNotification::where('id', $request->id)->first();
        $notification->title = $request->title;
        $notification->message = $request->message;
        $notification->save();

        return response()->json([
            'status' => true,
            'message' => 'Notification Updated Successfully',
        ]);
    }

    function getNotificationById($id)
    {
        $data = AdminNotification::where('id', $id)->first();
        echo json_encode($data);
    }

    function deleteNotification(Request $request)
    {
        $notification = AdminNotification::where('id', $request->notification_id)->first();
        $notification->delete();

        return response()->json([
            'status' => true,
            'message' => 'Notification Deleted Successfully',
        ]);
    }

    function addNotification(Request $request)
    {

        $notification = new AdminNotification;
        $notification->title = $request->title;
        $notification->message = $request->message;
        $notification->save();

        $title = $request->title;
        $message  = $request->message;
      
        GlobalFunction::sendPushNotificationToAllUsers($title, $message);

        return response()->json([
            'status' => true,
            'message' => 'Notification Send Successfully',
        ]);
     
    }

    public function repeatNotification(Request $request)
    {
        $title = $request->title;
        $message  = $request->message;

        GlobalFunction::sendPushNotificationToAllUsers($title, $message);

        return response()->json([
                'status' => true,
                'message' => 'Notification Repeat Successfully',
            ]);
    }

    function fetchAllNotification(Request $request)
    {

        $totalData =  AdminNotification::count();
        $rows = AdminNotification::orderBy('id', 'DESC')->get();

        $result = $rows;

        $columns = array(
            0 => 'id',
            1 => 'title'
        );

        $limit = $request->input('length');
        $start = $request->input('start');
        $order = $columns[$request->input('order.0.column')];
        $dir = $request->input('order.0.dir');
        $totalData = AdminNotification::count();
        $totalFiltered = $totalData;
        if (empty($request->input('search.value'))) {
            $result = AdminNotification::offset($start)
                ->limit($limit)
                ->orderBy($order, $dir)
                ->get();
        } else {
            $search = $request->input('search.value');
            $result =  AdminNotification::Where('title', 'LIKE', "%{$search}%")
                ->orWhere('message', 'LIKE', "%{$search}%")
                ->offset($start)
                ->limit($limit)
                ->orderBy($order, $dir)
                ->get();
            $totalFiltered = AdminNotification::where('title', 'LIKE', "%{$search}%")
                ->orWhere('message', 'LIKE', "%{$search}%")
                ->count();
        }
        $data = array();
        foreach ($result as $item) {


            $repeat = '<a href="#" data-title="' . $item->title . '" data-message="' . $item->message . '" class="me-3 btn btn-info px-4 text-white shadow-none repeat saveButton2" rel=' . $item->id . '>' . __('Repeat') . '</a>';
            $edit = '<a rel="' . $item->id . '" class="btn btn-success edit mr-2 text-white" data-title="' . $item->title . '" data-message="' . $item->message . '" > ' . __('Edit') . ' </a>';
            $delete = '<a rel="' . $item->id . '" class="btn btn-danger delete text-white"> ' . __('Delete') . ' </a>';
            $action = '<span class="float-end">' . $repeat . $edit . $delete . ' </span>';

 

            $data[] = array(
                $item->title,
                $item->message,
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

    function getAdminNotifications(Request $req)
    {
        $rules = [
            'start' => 'required',
            'count' => 'required',
        ];

        $validator = Validator::make($req->all(), $rules);
        if ($validator->fails()) {
            $messages = $validator->errors()->all();
            $msg = $messages[0];
            return response()->json(['status' => false, 'message' => $msg]);
        }

        $result =  AdminNotification::offset($req->start)
                                    ->limit($req->count)
                                    ->orderBy('id', 'DESC')
                                    ->get();


        if ($result->isEmpty()) {
            return response()->json([
                'status' => true,
                'message' => 'No data found',
                'data' => $result
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'data get successfully',
            'data' => $result
        ]);
    }

    function getUserNotifications(Request $req)
    {
        $rules = [
            'start' => 'required|integer|min:0',
            
            'count' => 'required|integer|min:1|max:100',
        ];

        $validator = Validator::make($req->all(), $rules);
        if ($validator->fails()) {
            $messages = $validator->errors()->all();
            $msg = $messages[0];
            return response()->json(['status' => false, 'message' => $msg]);
        }

        $viewer=auth('app_users')->user();
        $result=UserNotification::where('user_id',$viewer->id)->orderByDesc('id')
            ->offset((int)$req->start)->limit((int)$req->count)->get();
        $unlocked=\App\Services\PremiumAccess::plan($viewer->id)!=='free';
        $actorIds=$result->filter(fn($n)=>$unlocked || (int)$n->type!==4)->pluck('my_user_id')->unique();
        $actors=\App\Services\ProfileVisibility::query($viewer,\App\Models\Users::with('images'))
            ->whereIn('id',$actorIds)->get()->mapWithKeys(fn($u)=>[$u->id=>[
                'id'=>$u->id,'fullname'=>$u->fullname,'username'=>$u->username,'is_verified'=>$u->is_verified,
                'images'=>$u->images->map(fn($i)=>$i->only(['id','user_id','image']))
            ]])->all();
        if($actorIds->contains($viewer->id))$actors[$viewer->id]=['id'=>$viewer->id,'fullname'=>'KETUA','images'=>[]];
        $data=$result->map(fn($n)=>\App\Services\NotificationPrivacy::serialize($n,$viewer,$unlocked,$actors));
        return response()->json(['status'=>true,'data'=>$data])->header('Cache-Control','private, no-store');
    }
}
