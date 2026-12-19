<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    use HasFactory;
    public $table = "conversations";

    protected $fillable = [
        'conversation_id', 'user_a', 'user_b', 'last_message', 'last_message_by',
        'disappear_request_a','disappear_request_b','disappear_after_seconds','last_message_at', 'blocked_by_a', 'blocked_by_b', 'muted_by_a', 'muted_by_b', 'cleared_through_a', 'cleared_through_b',
    ];
    protected $casts = ['last_message'=>\App\Casts\EncryptedChatText::class,'last_body'=>\App\Casts\EncryptedChatText::class,'last_message_at'=>'datetime','disappear_request_a'=>'integer','disappear_request_b'=>'integer','disappear_after_seconds'=>'integer'];
    protected static function booted():void {
        static::saving(function($c){if($c->isDirty('last_message')&&$c->disappear_after_seconds>0)$c->last_message='Disappearing message';});
        static::saved(function($c){if(($c->wasChanged('blocked_by_a')&&$c->blocked_by_a)||($c->wasChanged('blocked_by_b')&&$c->blocked_by_b))\App\Services\LocationPrivacy::revokePair((int)$c->user_a,(int)$c->user_b);});
    }

    public function userA()
    {
        return $this->belongsTo(Users::class, 'user_a', 'id');
    }

    public function userB()
    {
        return $this->belongsTo(Users::class, 'user_b', 'id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class, 'conversation_id', 'conversation_id')->orderBy('created_at');
    }
}
