<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use HasFactory;
    public $table = "messages";

    protected $fillable = [
        'conversation_id', 'sender_id', 'receiver_id', 'body', 'message_type',
        'view_once','viewed_at','view_session_hash','view_session_expires_at','expires_at','privacy_purged_at','privacy_event','disappear_after_seconds','live_request_id', 'client_key', 'reply_to_id', 'media', 'is_read', 'read_at', 'is_deleted',
    ];
    protected $hidden = ['media','view_session_hash','view_session_expires_at'];
    protected $casts = ['body'=>\App\Casts\EncryptedChatText::class,'read_at'=>'datetime','expires_at'=>'datetime','viewed_at'=>'datetime','view_session_expires_at'=>'datetime','privacy_purged_at'=>'datetime','view_once'=>'boolean','disappear_after_seconds'=>'integer'];
    protected static function booted():void {
        static::addGlobalScope('privacy_expiry',function($q){
            if(\App\Services\PrivateMessages::supported())$q->where(fn($q)=>$q->whereNull('messages.expires_at')->orWhere('messages.expires_at','>',now()));
        });
        static::creating(fn($m)=>\App\Services\PrivateMessages::prepare($m));
    }

    public function sender()
    {
        return $this->belongsTo(Users::class, 'sender_id', 'id');
    }

    public function receiver()
    {
        return $this->belongsTo(Users::class, 'receiver_id', 'id');
    }
}
