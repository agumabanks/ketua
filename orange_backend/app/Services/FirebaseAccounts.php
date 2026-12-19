<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;

class FirebaseAccounts
{
    /** Delete only a UID obtained from a verified provider token, never a caller supplied identity. */
    public function delete(string $uid): void
    {
        $path = config('ketua.firebase_credentials_file');
        if (!is_string($path) || !is_file($path)) throw new CleanupReviewRequired('firebase_credentials');
        $client = new \Google\Client();
        $client->setHttpClient(new \GuzzleHttp\Client(['timeout'=>15]));
        $client->setAuthConfig($path);
        $client->addScope('https://www.googleapis.com/auth/identitytoolkit');
        $token = $client->fetchAccessTokenWithAssertion()['access_token'] ?? null;
        if (!$token) throw new CleanupReviewRequired('firebase_auth');
        $project = rawurlencode((string)config('ketua.firebase_project_id'));
        $response = Http::withToken($token)->timeout(15)->post('https://identitytoolkit.googleapis.com/v1/projects/'.$project.'/accounts:delete',['localId'=>$uid]);
        self::checkDeletion($response);
    }

    public static function checkDeletion(\Illuminate\Http\Client\Response $response): void
    {
        if ($response->successful()) return;
        $status = $response->status();
        if ($status === 400 && $response->json('error.message') === 'USER_NOT_FOUND') return;
        if ($status === 408 || $status === 429 || $status >= 500) {
            throw new \RuntimeException('firebase_transient');
        }

        // Do not store arbitrary provider messages, which may contain personal data.
        $reason = $response->json('error.message');
        if (in_array($reason, ['INVALID_LOCAL_ID', 'PERMISSION_DENIED', 'PROJECT_NOT_FOUND', 'INVALID_TENANT_ID'], true)) {
            throw new CleanupReviewRequired('firebase_'.strtolower($reason));
        }
        throw new CleanupReviewRequired('firebase_http_'.$status);
    }
}
