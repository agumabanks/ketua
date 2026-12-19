<?php
namespace App\Services;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProviderSubmission {
    private static function canonical($value) {
        if ($value instanceof \Illuminate\Http\UploadedFile) return [
            'sha256'=>hash_file('sha256',$value->getRealPath()),'size'=>$value->getSize(),'mime'=>$value->getMimeType(),
        ];
        if (is_array($value)) {
            if (!array_is_list($value)) ksort($value);
            return array_map([self::class,'canonical'],$value);
        }
        return $value;
    }
    public static function run(Request $request, string $kind, callable $save) {
        $request->validate(['request_key'=>'nullable|uuid']);
        return DB::transaction(function()use($request,$kind,$save){
            $user=auth('app_users')->user();
            $locked=DB::table('users')->where('id',$user->id)->lockForUpdate()->first();
            abort_unless($locked && !$locked->is_block,403);
            $payload=self::canonical($request->except('request_key'));
            $hash=hash('sha256',$kind.json_encode($payload,JSON_THROW_ON_ERROR));
            if($request->filled('request_key')){
                $old=DB::table('provider_submissions')->where('user_id',$user->id)->where('request_key',$request->request_key)->first();
                if($old){
                    if(!hash_equals($old->payload_hash,$hash))throw ValidationException::withMessages(['request_key'=>'This request was used for different details.']);
                    return response()->json(json_decode($old->response,true));
                }
            }
            $response=$save();
            if($request->filled('request_key') && $response->getData(true)['status']===true)DB::table('provider_submissions')->insert([
                'user_id'=>$user->id,'request_key'=>$request->request_key,'payload_hash'=>$hash,'response'=>$response->getContent(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            return $response;
        });
    }
}
