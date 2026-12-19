<?php
namespace App\Services;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

class EarnerAccess {
    public const CATEGORIES = [
        'airstay'=>'AirStay accommodation','events'=>'Events & tickets','parties'=>'Parties & nightlife',
        'spa'=>'Massage & spa','date_venues'=>'Date venues','creator'=>'Creator content, paid Stars & gifts',
        'live_host'=>'Live hosting','other'=>'Other services',
    ];
    public const GUIDE = [
        'airstay'=>'Offer accommodation in Explore AirStay. Add availability and prices after your listing is approved.',
        'events'=>'Create events with ticket prices and capacity for Explore Events & tickets.',
        'parties'=>'List parties and nightlife experiences in Explore Party tonight.',
        'spa'=>'Offer massage and spa appointments with prices and availability in Explore.',
        'date_venues'=>'Offer date venues and reservable experiences in Explore.',
        'creator'=>'Submit original private images or videos for Creator exclusives. Funded gifts, paid Stars and settled sales qualify for cash earnings. Free Stars do not.',
        'live_host'=>'After approval, open Live rooms in Explore. Create a public live with free or ticketed entry, or set a paid VIP ticket price. Anyone who pays can join VIP; invitations promote the show and never replace payment. Receive optional funded gifts through your earnings account.',
        'other'=>'Describe your service in your application. An administrator will confirm how it can be offered before publication.',
    ];
    public static function approved(?int $userId,string $category): bool {
        if(!$userId)return false;
        $user=DB::table('users')->find($userId);
        if(!$user || $user->is_block || ($user->moderation_status??'active')==='banned')return false;
        return Schema::hasTable('earner_services') && DB::table('earner_services')->where('user_id',$userId)->where('category',$category)->where('status','approved')->exists();
    }
    public static function giftApproved(int $id):bool {return self::approved($id,'creator')||self::approved($id,'live_host');}
    public static function require(int $userId,string $category): void {
        if(!self::approved($userId,$category))throw ValidationException::withMessages(['category'=>'Apply for '.(self::CATEGORIES[$category]??$category).' under Earn and wait for admin approval before offering this service.']);
    }
    public static function placeCategory(string $category): string {return ['stay'=>'airstay','date'=>'date_venues','spa'=>'spa'][$category];}
    public static function eventCategory(string $category): string {return ['event'=>'events','party'=>'parties','live'=>'live_host'][$category];}
}
