<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminSecurity extends Model
{
    protected $table = 'admin_security';
    protected $primaryKey = 'admin_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['secret', 'recovery_hashes', 'last_counter'];
    protected $casts = [
        'secret' => 'encrypted',
        'recovery_hashes' => 'encrypted:array',
        'confirmed_at' => 'datetime',
        'last_counter' => 'integer',
    ];
}
