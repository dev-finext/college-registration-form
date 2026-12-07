<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegistrationRequest;
use App\Mail\RegistrationSubmitted;
use App\Services\Registration\RegistrationCard;
use App\Support\ClientConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

class RegistrationController extends Controller
{
    public function show(?string $branch = null): View
    {
        return view('registration.form', [
            'clientConfig' => ClientConfig::make($branch),
            'assetBase' => rtrim(asset(''), '/').'/',
        ]);
    }

    public function token(Request $request): JsonResponse
    {
        return response()->json(['token' => $request->session()->token()]);
    }

    public function store(RegistrationRequest $request, RegistrationCard $card): JsonResponse
    {
        $branchName = config('registration.branches.'.$request->input('branch').'.name');

        // Honeypot: bots get a normal-looking answer and nothing is sent.
        if (filled($request->input('website'))) {
            return response()->json(['ok' => true, 'branch' => $branchName]);
        }

        $validated = $request->validated();
        // Uploaded files never join $data: it feeds the lock key, the PDF card,
        // the Mailable's public props and the duplicate-window cache key, none
        // of which should carry an UploadedFile instance around.
        $dischargeCertificate = $request->file('dischargeCertificate');
        $certificateFiles = $request->file('certificates') ?? [];
        $data = Arr::except($validated, ['dischargeCertificate', 'certificates']);
        $data['dischargeCertificateAttached'] = $dischargeCertificate !== null;
        $data['certificatesCount'] = count($certificateFiles);

        $branch = config('registration.branches.'.$data['branch']);

        // Block the same candidate re-sending the same registration in a short window.
        $lockKey = 'registration:'.sha1($data['idNumber'].'|'.$data['branch'].'|'.$data['major']);
        if (! Cache::add($lockKey, true, now()->addMinutes(config('registration.duplicate_window_minutes')))) {
            return response()->json([
                'message' => 'טופס הרישום כבר נשלח. אם צריך לעדכן פרטים, אפשר לפנות לשלוחה.',
            ], 409);
        }

        try {
            $submittedAt = now();
            $testMode = ! app()->environment('production');
            $recipients = $testMode ? [config('registration.test_recipient')] : $branch['emails'];
            $pdf = $card->pdf($data, $submittedAt);
            $extraAttachments = self::readAttachments($dischargeCertificate, $certificateFiles, $data['idNumber']);

            Mail::to($recipients)->send(new RegistrationSubmitted($data, $pdf, $submittedAt, $testMode, $extraAttachments));
        } catch (Throwable $e) {
            Cache::forget($lockKey);
            Log::error('Registration email failed', ['branch' => $data['branch'], 'error' => $e->getMessage()]);

            return response()->json([
                'message' => 'אירעה תקלה בשליחת הטופס. הפרטים שמורים במכשיר, אפשר לנסות שוב בעוד כמה דקות.',
            ], 503);
        }

        return response()->json([
            'ok' => true,
            'branch' => $branch['name'],
            // The candidate's own copy: handed back once, never persisted or re-fetchable.
            'pdf' => base64_encode($pdf),
            'pdfFilename' => RegistrationCard::filename($data, $submittedAt),
        ]);
    }

    /**
     * Reads uploaded files into raw bytes for the Mailable, with filenames
     * generated here rather than trusted from the client.
     *
     * @param  array<int, UploadedFile>  $certificateFiles
     * @return array<int, array{name: string, contents: string, mime: string}>
     */
    private static function readAttachments(?UploadedFile $dischargeCertificate, array $certificateFiles, string $idNumber): array
    {
        $attachments = [];

        if ($dischargeCertificate) {
            $attachments[] = [
                'name' => 'discharge-certificate-'.$idNumber.'.'.$dischargeCertificate->getClientOriginalExtension(),
                'contents' => file_get_contents($dischargeCertificate->getRealPath()),
                'mime' => $dischargeCertificate->getMimeType(),
            ];
        }

        foreach (array_values($certificateFiles) as $i => $file) {
            $attachments[] = [
                'name' => 'certificate-'.($i + 1).'-'.$idNumber.'.'.$file->getClientOriginalExtension(),
                'contents' => file_get_contents($file->getRealPath()),
                'mime' => $file->getMimeType(),
            ];
        }

        return $attachments;
    }
}
