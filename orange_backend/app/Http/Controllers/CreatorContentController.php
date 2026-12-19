<?php
namespace App\Http\Controllers;

use App\Services\{EarnerAccess, ProviderSubmission};
use App\Models\GlobalFunction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};

class CreatorContentController extends Controller
{
    public function mine()
    {
        return response()->json(['status'=>true,'data'=>DB::table('premium_content')
            ->where('creator_id',auth('app_users')->id())->orderByDesc('id')->limit(100)
            ->get(['id','title','description','currency_code','amount_minor','published','created_at'])]);
    }

    public function submit(Request $request)
    {
        EarnerAccess::require(auth('app_users')->id(), 'creator');
        $v=$request->validate([
            'request_key'=>'required|uuid','title'=>'required|string|min:2|max:120',
            'description'=>'required|string|min:10|max:5000',
            'currency_code'=>'required|exists:currencies,code',
            'amount_minor'=>'required|integer|min:1|max:1000000000',
            'media'=>'required|file|mimetypes:image/jpeg,image/png,image/webp,video/mp4|max:25600',
        ]);
        (new PlaceController)->enabledCurrency($v['currency_code']);
        $file=$request->file('media');
        $request->merge(['media_sha256'=>hash_file('sha256',$file->getRealPath())]);
        $path=null;
        try {
            return ProviderSubmission::run($request, 'creator-content', function () use ($request,$v,$file,&$path) {
                EarnerAccess::require(auth('app_users')->id(), 'creator');
                try {
                    $path=GlobalFunction::saveFileAndGivePath($file,['jpg','jpeg','png','webp','mp4'],25*1024*1024,'local','premium-content');
                } catch (\InvalidArgumentException | \RuntimeException $e) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['media'=>'Choose a valid image or MP4 up to 25 MB.']);
                }
                $id=DB::table('premium_content')->insertGetId([
                    'creator_id'=>auth('app_users')->id(),'title'=>$v['title'],'description'=>$v['description'],
                    'currency_code'=>$v['currency_code'],'amount_minor'=>$v['amount_minor'],
                    'media_path'=>$path,'mime'=>$file->getMimeType(),'published'=>false,
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                return response()->json(['status'=>true,'data'=>['id'=>$id],'message'=>'Content submitted. An administrator must review and publish it before it appears in Explore.']);
            });
        } catch (\Throwable $e) {
            if ($path) Storage::disk('local')->delete($path);
            throw $e;
        }
    }
}
