<?php
namespace App\Services;

use App\Models\{Users,UserNotification};

class NotificationPrivacy
{
    public static function serialize(UserNotification $notification, Users $viewer, bool $likesUnlocked, array $actors): array
    {
        $data=$notification->only(['id','user_id','my_user_id','item_id','type','message','created_at','updated_at']);
        if((int)$notification->type===4 && !$likesUnlocked){
            return array_merge($data,['my_user_id'=>null,'item_id'=>null,'user'=>null,'locked'=>true,
                'action'=>'unlock_likes','message'=>'Someone liked you. See who it is with Gold.']);
        }
        if((int)$notification->type===8 && $notification->action==='earn' && (int)$notification->user_id===(int)$viewer->id && (int)$notification->my_user_id===(int)$viewer->id){
            $data['action']='earn';$actors[$viewer->id]=['id'=>$viewer->id,'fullname'=>'KETUA','images'=>[]];
        }
        $actor=$actors[$notification->my_user_id]??null;
        $data['locked']=false;
        $data['user']=$actor;
        if(!$actor){
            $data['my_user_id']=null;$data['item_id']=null;
            $data['message']='KETUA update';
        } elseif((int)$notification->type===4){
            // Never reuse legacy message strings containing identities or profile URLs.
            $data['message']='Liked your profile';
        }
        return $data;
    }
}
