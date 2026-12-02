<?php

namespace App\ResellerCore;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Others\KYC\Models\Verification;
use Paymenter\Extensions\Others\KYC\Services\KycService;

final class KycOcr
{
    private const ENDPOINT = 'http://kyc-ocr:8081/scan';

    private const HEALTH = 'http://kyc-ocr:8081/health';

    private const MAX_BYTES = 5 * 1024 * 1024;

    public static function canScan(?User $actor): bool
    {
        return ($actor?->hasPermission('admin.reseller.applications.view') ?? false)
            && $actor->hasPermission('admin.reseller.applications.review')
            && KycService::staffCan($actor, 'admin.kyc.view')
            && KycService::staffCan($actor, 'admin.kyc.review');
    }

    public static function scan(User $actor, Application $application): string
    {
        abort_unless(self::canScan($actor), 403);
        $token = config('reseller.kyc_ocr_token');
        if (!config('reseller.kyc_ocr_enabled') || !is_string($token) || strlen($token) < 32
            || !Schema::hasTable('kyc_verifications') || !Schema::hasTable('kyc_documents')) {
            return 'unavailable';
        }

        try {
            return Cache::lock('reseller-kyc-ocr', 30)->get(function () use ($actor, $application, $token): string {
                $verification = Verification::where('user_id', $application->user_id)->first();
                $document = $verification?->documents()->where('user_id', $application->user_id)
                    ->where('type', 'front')->latest('id')->first();
                if (!$document || !in_array($document->mime, ['image/jpeg', 'image/png', 'image/webp'], true)
                    || $document->size < 1 || $document->size > self::MAX_BYTES) {
                    return 'no_document';
                }

                $number = KycService::normalizeNumber($verification->doc_number);
                if (!KycService::validNumber((string) $verification->doc_kind, $number)) {
                    return 'no_document';
                }
                $bytes = KycService::readDocument($document);
                if (strlen($bytes) !== (int) $document->size || !hash_equals($document->sha256, hash('sha256', $bytes))) {
                    return 'unavailable';
                }

                $response = Http::withToken($token)->allowStrayRequests([self::ENDPOINT])
                    ->withOptions(['proxy' => '', 'allow_redirects' => false])
                    ->withBody($bytes, $document->mime)
                    ->connectTimeout(2)->timeout(19)->post(self::ENDPOINT);
                $text = $response->successful() && strlen($response->body()) <= 40000 ? $response->json('text') : null;
                if (!is_string($text) || strlen($text) > 32768 || !$document->fresh()) {
                    return 'unavailable';
                }

                $found = self::containsNumber($text, $number);
                Activity::record($actor, 'kyc_ocr_scanned', $application);

                return $found ? 'number_located' : 'inconclusive';
            }) ?: 'busy';
        } catch (\Exception) {
            // Request, storage and database exceptions can include sensitive evidence.
            return 'unavailable';
        }
    }

    public static function health(User $actor): ?array
    {
        abort_unless($actor->hasPermission('admin.reseller.settings.manage'), 403);
        $token = config('reseller.kyc_ocr_token');
        if (!config('reseller.kyc_ocr_enabled') || !is_string($token) || strlen($token) < 32) {
            return null;
        }
        try {
            $response = Http::withToken($token)->allowStrayRequests([self::HEALTH])
                ->withOptions(['proxy' => '', 'allow_redirects' => false])
                ->connectTimeout(1)->timeout(3)->get(self::HEALTH);
            if (!$response->successful() || strlen($response->body()) > 1024 || $response->json('engine') !== 'tesseract'
                || $response->json('status') !== 'ready' || $response->json('scan_capacity') !== 1) {
                return null;
            }
            return [
                'memory_mb' => is_int($memory = $response->json('memory_bytes')) ? round($memory / 1048576, 1) : null,
                'cpu_seconds' => is_numeric($cpu = $response->json('cpu_seconds')) ? round((float) $cpu, 1) : null,
            ];
        } catch (\Exception) {
            return null;
        }
    }

    public static function containsNumber(string $text, string $number): bool
    {
        if (!preg_match('/\A[A-Z0-9]{6,20}\z/', $number)) {
            return false;
        }

        $pattern = implode('[ \t/-]*', str_split($number));

        return preg_match('~(?<![A-Za-z0-9])' . $pattern . '(?![A-Za-z0-9])~', $text) === 1;
    }
}
