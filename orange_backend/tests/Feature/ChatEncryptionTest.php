<?php

namespace Tests\Feature;

use App\Casts\EncryptedChatText;
use App\Http\Controllers\ChatController;
use App\Models\{Conversation, Message};
use App\Services\PrivateMessages;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatEncryptionTest extends ProfileFixture
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_10_09_100000_create_chat_tables.php'))->up();
        (require database_path('migrations/2026_10_10_080006_chat_history_visibility.php'))->up();
        DB::statement('ALTER TABLE messages ADD COLUMN reply_to_id INTEGER');
        PrivateMessages::resetSchema();
        Conversation::create(['conversation_id'=>'1_2','user_a'=>1,'user_b'=>2,'last_message'=>'Preview private text']);
    }

    public function test_message_and_preview_are_encrypted_while_api_returns_original_text(): void
    {
        $message = Message::create(['conversation_id'=>'1_2','sender_id'=>1,'receiver_id'=>2,'body'=>'Private message text','message_type'=>'text']);
        $raw = DB::table('messages')->value('body');
        $this->assertStringStartsWith(EncryptedChatText::PREFIX, $raw);
        $this->assertStringNotContainsString('Private message text', $raw);
        $this->assertSame('Private message text', $message->fresh()->body);
        $this->assertStringNotContainsString('Preview private text', DB::table('conversations')->value('last_message'));
        $this->assertSame('Preview private text', Conversation::first()->last_message);
        $inbox = (new ChatController())->conversations(Request::create('/','POST'))->getData(true);
        $this->assertSame('Private message text', $inbox['data'][0]['last_message']);
        $messages = (new ChatController())->messages(Request::create('/','POST',['conversation_id'=>'1_2']))->getData(true);
        $this->assertSame('Private message text', $messages['data'][0]['body']);
    }

    public function test_legacy_backfill_is_idempotent_preserves_nulls_and_plaintext_history_is_readable(): void
    {
        DB::table('messages')->insert(['conversation_id'=>'1_2','sender_id'=>1,'receiver_id'=>2,'body'=>'Old plaintext','message_type'=>'text']);
        $this->assertSame('Old plaintext', Message::first()->body);
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('security:encrypt-chat-text'));
        $once = DB::table('messages')->value('body');
        $this->assertSame('Old plaintext', Message::first()->body);
        $this->assertStringStartsWith(EncryptedChatText::PREFIX, $once);
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('security:encrypt-chat-text'));
        $this->assertSame($once, DB::table('messages')->value('body'));
        $this->assertNull(EncryptedChatText::encrypt(null));
    }

    public function test_tampered_ciphertext_fails_authentication(): void
    {
        $encrypted = EncryptedChatText::encrypt('private');
        $this->expectException(DecryptException::class);
        EncryptedChatText::decrypt($encrypted.'tampered');
    }
}
