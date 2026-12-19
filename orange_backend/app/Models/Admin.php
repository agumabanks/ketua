<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Admin extends Model
{
    use HasFactory;

    public $table = "admin_user";
    public $timestamps = false;

    /** Full administrator — every admin screen and action (`admin` middleware). */
    public const TYPE_ADMIN = 1;

    /** Marketing staff — client growth dashboard + basic client list only. */
    public const TYPE_MARKETING = 3;

    public static function isMarketingType($type): bool
    {
        return (int) $type === self::TYPE_MARKETING;
    }
}
