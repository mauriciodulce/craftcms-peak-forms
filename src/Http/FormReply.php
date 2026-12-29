<?php

namespace MauricioDulce\PeakForms\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use MauricioDulce\PeakForms\Models\Form;
use Symfony\Component\HttpFoundation\Response;

/** Nothing goes through the session: scripts get JSON without the answers, and other browsers a page of their own. */
final class FormReply
{
    public static function sent(Request $request, Form $form): Response
    {
        return self::reply($request, $form, ['sent' => true], 201);
    }

    /** @param array<string, string> $errors Keyed by field handle. */
    public static function refused(Request $request, Form $form, string $message, array $errors = [], int $status = 422): Response
    {
        return self::reply($request, $form, ['message' => $message, 'errors' => $errors], $status);
    }

    /** @param array{sent?: bool, message?: string, errors?: array<string, string>} $reply */
    private static function reply(Request $request, Form $form, array $reply, int $status): Response
    {
        $response = $request->expectsJson()
            ? response()->json([...$reply, 'errors' => (object) ($reply['errors'] ?? [])], $status)
            : response()->view('craftcms-peak-forms::form.page', [
                'form' => $form,
                'sent' => $reply['sent'] ?? false,
                'message' => $reply['message'] ?? null,
                'fieldErrors' => $reply['errors'] ?? [],
                'answers' => $request->input('answers'),
                'back' => self::back($request),
            ], $status);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private static function back(Request $request): string
    {
        $referer = (string) $request->headers->get('referer');

        // After a second attempt it is this same address, which only takes submissions.
        return Str::startsWith($referer, $request->getSchemeAndHttpHost().'/') && $referer !== $request->url() ? $referer : url('/');
    }
}
