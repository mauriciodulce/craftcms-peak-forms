<?php

namespace MauricioDulce\PeakForms\Mail;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Email\Data\MailSettings;
use CraftCms\Cms\Email\Mailables\CraftMailable;
use CraftCms\Cms\Support\Url;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Models\Notification;
use MauricioDulce\PeakForms\Models\Submission;

/** Says that there is a submission and where it is. It never gets the answers, except an address to reply to. */
class SubmissionNotification extends CraftMailable
{
    /** From here on, the email is in the hands of the mail server. */
    public private(set) bool $isWritten = false;

    private readonly ?string $replyToAddress;

    public function __construct(
        private readonly Notification $notification,
        private readonly Delivery $delivery,
        #[\SensitiveParameter] private readonly ?Submission $submission,
    ) {
        $this->replyToAddress = $notification->replyToFor($submission);
        $this->withSymfonyMessage(fn () => $this->isWritten = true);
    }

    public function envelope(): Envelope
    {
        $subject = trim((string) preg_replace('/\p{C}+/u', ' ', $this->notification->subject));

        return new Envelope(
            to: $this->notification->recipients,
            subject: $this->submission === null ? "Test: {$subject}" : $subject,
        );
    }

    /** Every try has the same ID, so a mail server can tell a repeated email. Automatic replies must not reach the visitor. */
    public function headers(): Headers
    {
        return new Headers(
            messageId: $this->delivery->uid.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'),
            text: ['Auto-Submitted' => 'auto-generated', 'X-Auto-Response-Suppress' => 'All'],
        );
    }

    public function content(): Content
    {
        $id = $this->delivery->submissionId;

        return new Content(
            view: 'craftcms-peak-forms::mail.submission',
            text: 'craftcms-peak-forms::mail.submission-text',
            with: [
                'text' => $this->notification->text,
                'formName' => $this->delivery->formName,
                'date' => ($this->submission->dateCreated ?? now())->format('F j, Y, g:i A T'),
                'submissionId' => $id,
                'url' => self::panelUrl(SubmissionElement::cpIndexUri().($id === null ? '' : "/{$id}")),
            ],
        );
    }

    protected function applyEmailSettings(): MailSettings
    {
        $settings = parent::applyEmailSettings();

        if ($this->replyToAddress !== null) {
            $this->replyTo = [];
            $this->replyTo($this->replyToAddress);
        }

        return $settings;
    }

    /** Craft would take the host from the request, and anyone can make the request that runs the queue. */
    private static function panelUrl(string $path): string
    {
        $base = Cms::config()->routing->baseCpUrl ?: config('app.url');

        return rtrim((string) $base, '/').'/'.Url::prependCpTrigger($path);
    }
}
