<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminUserProfileController;
use App\Models\Users;
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Validation\ValidationException;

class AdminUserProfileTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['name','email','email_verified_at','password','about','country','state','city','instagram','facebook','youtube','gender_preferred','age_preferred_min','age_preferred_max','distance_preference','relationship_goal_id','religion_key','language_keys','app_language','location_accuracy_m','location_updated_at','firebase_uid','phone_verified_at','login_type'] as $field) DB::statement("ALTER TABLE users ADD COLUMN $field TEXT");
        foreach (['is_notification','is_video_call','can_go_live'] as $field) DB::statement("ALTER TABLE users ADD COLUMN $field INTEGER DEFAULT 0");
        DB::statement('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_type TEXT, tokenable_id INTEGER, name TEXT, token TEXT, abilities TEXT, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE interests (id INTEGER PRIMARY KEY, title TEXT)');
        DB::statement('CREATE TABLE languages (id INTEGER PRIMARY KEY, title TEXT)');
        DB::statement('CREATE TABLE religions (id INTEGER PRIMARY KEY, title TEXT)');
        DB::statement('CREATE TABLE relationship_goals (id INTEGER PRIMARY KEY, title TEXT)');
        DB::table('users')->where('id',1)->update(['fullname'=>'Original user','username'=>'original','dob'=>'1990-01-01','name'=>'account','email'=>'original@example.com','identity'=>'original-identity','password'=>Hash::make('original-password'),'wallet'=>750]);
        DB::table('interests')->insert(['id'=>1,'title'=>'Cooking']);
        DB::table('languages')->insert(['id'=>1,'title'=>'English']);
        Storage::fake('public');
    }

    private function revision(): string
    {
        return AdminUserProfileController::revision(Users::with('images')->findOrFail(1));
    }

    private function save(array $values = [], array $files = [])
    {
        $request = Request::create('/editUser/1','POST', $values + ['profile_revision'=>$this->revision()], [], $files);
        return (new AdminUserProfileController)->update($request,1);
    }

    public function test_admin_can_edit_profile_preferences_and_flags_without_losing_sessions_or_wallet(): void
    {
        $token=Users::find(1)->createToken('existing');
        $this->save(['fullname'=>'Edited name','username'=>'edited','bio'=>'New bio','about'=>'New about','dob'=>'1992-05-12','gender'=>2,'gender_preferred'=>3,'age_preferred_min'=>25,'age_preferred_max'=>50,'lattitude'=>0.32,'longitude'=>32.58,'interest_ids'=>[1],'languages_selected'=>['English'],'is_verified'=>2,'can_go_live'=>2,'anonymous'=>1,'wallet'=>999999,'firebase_uid'=>'forged']);
        $user=Users::find(1);
        $this->assertSame('Edited name',$user->fullname);
        $this->assertSame('edited',$user->username);
        $this->assertSame('1',$user->interests);
        $this->assertSame('English',$user->language_keys);
        $this->assertSame(2,(int)$user->is_verified);
        $this->assertSame(1,(int)$user->anonymous);
        $this->assertSame(750,(int)$user->wallet);
        $this->assertNull($user->firebase_uid);
        $this->assertNotNull($token->accessToken->fresh());
    }

    public function test_photos_can_be_replaced_removed_reordered_and_added_together(): void
    {
        foreach ([1,2,3] as $id) {
            DB::table('images')->insert(['id'=>$id,'user_id'=>1,'image'=>"uploads/old-$id.jpg",'sort_order'=>$id]);
            Storage::disk('public')->put("uploads/old-$id.jpg",'old file');
        }
        $this->save(['delete_photos'=>[2],'photo_order'=>[3,2,1]],[
            'replace_photos'=>[1=>UploadedFile::fake()->image('replacement.jpg')],
            'photos'=>[UploadedFile::fake()->image('new.png')],
        ]);
        $photos=Users::with('images')->find(1)->images;
        $this->assertCount(3,$photos);
        $this->assertSame(3,(int)$photos[0]->id);
        $this->assertSame(1,(int)$photos[1]->id);
        $this->assertSame([0,1,2],$photos->pluck('sort_order')->map(fn($v)=>(int)$v)->all());
        Storage::disk('public')->assertMissing('uploads/old-1.jpg');
        Storage::disk('public')->assertMissing('uploads/old-2.jpg');
        foreach ($photos as $photo) Storage::disk('public')->assertExists($photo->image);
    }

    public function test_other_users_photos_cannot_be_modified(): void
    {
        DB::table('images')->insert(['id'=>9,'user_id'=>2,'image'=>'uploads/other.jpg','sort_order'=>0]);
        try {
            $this->save(['fullname'=>'Should roll back','delete_photos'=>[9]]);
            $this->fail('Foreign photo accepted.');
        } catch (ValidationException $e) {
            $this->assertSame('Original user',Users::find(1)->fullname);
            $this->assertSame(1,DB::table('images')->where('id',9)->count());
        }
    }

    public function test_failed_save_cleans_staged_uploads_and_preserves_original_files(): void
    {
        DB::table('images')->insert(['id'=>1,'user_id'=>1,'image'=>'uploads/original.jpg','sort_order'=>0]);
        Storage::disk('public')->put('uploads/original.jpg','original');
        DB::statement("CREATE TRIGGER reject_profile_save BEFORE UPDATE ON users BEGIN SELECT RAISE(ABORT, 'fixture rollback'); END");
        try {
            $this->save(['fullname'=>'Fail'],['replace_photos'=>[1=>UploadedFile::fake()->image('replacement.jpg')]]);
            $this->fail('Expected failed save.');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame('uploads/original.jpg',DB::table('images')->value('image'));
            $this->assertSame(['uploads/original.jpg'],Storage::disk('public')->allFiles());
        }
    }

    public function test_password_reset_revokes_only_this_users_sessions_and_keeps_blank_passwords(): void
    {
        $first=Users::find(1)->createToken('first');
        $other=Users::find(2)->createToken('other');
        $original=Users::find(1)->password;
        $this->save(['password'=>null]);
        $this->assertSame($original,Users::find(1)->password);
        $this->assertNotNull($first->accessToken->fresh());
        $this->save(['password'=>'new-test-password','password_confirmation'=>'new-test-password']);
        $this->assertTrue(Hash::check('new-test-password',Users::find(1)->password));
        $this->assertNull($first->accessToken->fresh());
        $this->assertNotNull($other->accessToken->fresh());
    }

    public function test_stale_profile_does_not_overwrite_a_mobile_edit(): void
    {
        $revision=$this->revision();
        DB::table('users')->where('id',1)->update(['bio'=>'Edited on mobile']);
        try {
            $this->save(['profile_revision'=>$revision,'bio'=>'Stale admin edit']);
            $this->fail('Stale profile accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('profile_revision',$e->errors());
            $this->assertSame('Edited on mobile',Users::find(1)->bio);
        }
    }

    public function test_edit_page_and_save_require_an_administrator(): void
    {
        $this->get('/editUser/1')->assertRedirect('/admin/login');
        $this->withSession(['user_name'=>'viewer','user_type'=>2])->post('/editUser/1',['fullname'=>'Unauthorized'])->assertForbidden();
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/editUser/1')->assertOk()->assertSee('Profile photos')->assertSee('Save profile and photos');
        $this->withSession(['user_name'=>'admin','user_type'=>1])->post('/editUser/1',['fullname'=>'Saved via form','profile_revision'=>$this->revision()])->assertRedirect(route('editUser',1));
        $this->assertSame('Saved via form',Users::find(1)->fullname);
    }

    public function test_validation_rejects_underage_dates_duplicate_names_and_executable_uploads(): void
    {
        DB::table('users')->where('id',2)->update(['username'=>'taken']);
        try {
            $this->save(['dob'=>now()->subYears(17)->format('Y-m-d'),'username'=>'taken'],['photos'=>[UploadedFile::fake()->create('script.php',1,'application/x-php')]]);
            $this->fail('Invalid profile accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('dob',$e->errors());
            $this->assertArrayHasKey('username',$e->errors());
            $this->assertArrayHasKey('photos.0',$e->errors());
            $this->assertSame([],Storage::disk('public')->allFiles());
        }
    }

    public function test_phone_sign_in_change_clears_old_provider_proof_and_revokes_sessions(): void
    {
        DB::table('users')->where('id',1)->update(['login_type'=>4,'firebase_uid'=>'old-provider','phone_verified_at'=>now()]);
        $token=Users::find(1)->createToken('existing');
        $this->save(['new_phone'=>'+256700000001']);
        $user=Users::find(1);
        $this->assertSame('phone:'.hash('sha256','+256700000001'),$user->identity);
        $this->assertNull($user->firebase_uid);
        $this->assertNull($user->phone_verified_at);
        $this->assertNull($token->accessToken->fresh());
        $this->assertSame('+256700000001',$user->phone_number);
        $this->assertNotSame('+256700000001',DB::table('users')->where('id',1)->value('phone_number'));
        $this->assertArrayNotHasKey('phone_number',$user->toArray());
    }

    public function test_details_show_private_contact_and_handle_missing_relationship_goals(): void
    {
        $user=Users::find(1);
        $user->phone_number='+256700000001';
        $user->save();
        $this->withSession(['user_name'=>'admin','user_type'=>1])->get('/viewUserDetails/1')
            ->assertOk()->assertSee('+256700000001')->assertSee('Contact details')
            ->assertSee('Not SMS-verified')->assertSee('Edit profile &amp; photos',false)
            ->assertDontSee($user->password);
        $this->withSession(['user_name'=>'viewer','user_type'=>2])->get('/viewUserDetails/1')->assertForbidden();
    }

    public function test_legacy_phone_is_recorded_only_after_successful_password_login(): void
    {
        DB::table('users')->where('id',1)->update(['login_type'=>4,'identity'=>'phone:'.hash('sha256','+256700000001')]);
        $controller=new \App\Http\Controllers\AuthController;
        $failed=$controller->loginPhone(Request::create('/','POST',['phone'=>'+256700000001','password'=>'wrong-password']));
        $this->assertFalse($failed->getData(true)['status']);
        $this->assertNull(Users::find(1)->phone_number);
        $success=$controller->loginPhone(Request::create('/','POST',['phone'=>'+256700000001','password'=>'original-password']));
        $this->assertTrue($success->getData(true)['status']);
        $this->assertSame('+256700000001',Users::find(1)->phone_number);
        $this->assertNull(Users::find(1)->phone_verified_at);
        $this->assertArrayNotHasKey('phone_number',$success->getData(true)['data']);
    }

    public function test_admin_can_remove_all_profile_photos_for_moderation(): void
    {
        DB::table('images')->insert(['id'=>1,'user_id'=>1,'image'=>'uploads/remove.jpg','sort_order'=>0]);
        Storage::disk('public')->put('uploads/remove.jpg','fixture');
        $this->save(['delete_photos'=>[1]]);
        $this->assertSame(0,DB::table('images')->where('user_id',1)->count());
        Storage::disk('public')->assertMissing('uploads/remove.jpg');
    }

    public function test_photo_limit_does_not_leave_uploaded_files_or_partial_profile_changes(): void
    {
        foreach(range(1,6) as $id) DB::table('images')->insert(['id'=>$id,'user_id'=>1,'image'=>"uploads/$id.jpg",'sort_order'=>$id]);
        try {
            $this->save(['fullname'=>'Over limit'],['photos'=>[UploadedFile::fake()->image('extra.jpg')]]);
            $this->fail('Photo limit was bypassed.');
        } catch (ValidationException $e) {
            $this->assertSame(6,DB::table('images')->where('user_id',1)->count());
            $this->assertSame('Original user',Users::find(1)->fullname);
            $this->assertSame([],Storage::disk('public')->allFiles());
        }
    }
}
