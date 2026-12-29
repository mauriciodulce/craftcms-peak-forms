<?php

namespace MauricioDulce\PeakForms\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Http\NotificationScreen;
use MauricioDulce\PeakForms\Http\ReplyToOptions;
use MauricioDulce\PeakForms\Models\Notification;

class NotificationRequest extends FormRequest
{
    private const int MOST_RECIPIENTS = 50;

    private Notification $notification;

    public function notification(): Notification
    {
        return $this->notification ??= $this->filled('id')
            ? Notification::query()->findOrFail($this->integer('id'))
            : new Notification(['formUid' => app(Forms::class)->find($this->string('formUid')->value())->uid ?? abort(404)]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $oneLine = 'not_regex:/\p{C}/u';

        return [
            'name' => ['required', 'string', 'max:255', $oneLine],
            'enabled' => ['nullable', 'boolean'],
            'recipients' => ['bail', 'required', 'string', $this->checkRecipients(...)],
            'subject' => ['required', 'string', 'max:200', $oneLine],
            'replyTo' => ['required', Rule::in(array_column(ReplyToOptions::for($this->notification()), 'value'))],
            'replyToAddress' => ['nullable', 'required_if:replyTo,'.Notification::FIXED_ADDRESS, 'string', 'max:255', 'email:filter'],
            'text' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Whoever changes the recipients would choose who gets an answer that they cannot see.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $saved = $this->notification();

            if (! NotificationScreen::isRestricted($saved) || $this->input('replyTo') !== $saved->replyTo) {
                return;
            }

            if (array_diff($saved->recipients, $this->recipients()) !== [] || array_diff($this->recipients(), $saved->recipients) !== []) {
                $validator->errors()->add('recipients', NotificationScreen::RESTRICTED);
            }

            if ($this->boolean('enabled') && ! $saved->enabled) {
                $validator->errors()->add('enabled', NotificationScreen::RESTRICTED);
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'recipients.required' => 'Write at least one email address.',
            'replyTo.in' => 'Only somebody who can see the submissions of this form can choose an answer of the visitor.',
            'replyToAddress.required_if' => 'Write the address that gets the replies.',
            'not_regex' => 'Write it in one line, without hidden characters.',
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return [
            ...Arr::only($this->validated(), ['name', 'subject', 'replyTo', 'replyToAddress', 'text']),
            'enabled' => $this->boolean('enabled'),
            'recipients' => $this->recipients(),
        ];
    }

    private function checkRecipients(string $attribute, string $value, Closure $fail): void
    {
        $recipients = $this->recipients();
        $wrong = array_filter($recipients, fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) === false);

        match (true) {
            $recipients === [] => $fail('Write at least one email address.'),
            $wrong !== [] => $fail('Not an email address: '.implode(', ', $wrong)),
            count($recipients) > self::MOST_RECIPIENTS => $fail('Write '.self::MOST_RECIPIENTS.' addresses at most.'),
            default => null,
        };
    }

    /** @return list<string> */
    private function recipients(): array
    {
        $addresses = array_map(trim(...), preg_split('/[\r\n,;]+/', $this->string('recipients')->value()) ?: []);
        $addresses = array_filter($addresses, fn (string $address): bool => $address !== '');

        return array_values(array_intersect_key($addresses, array_unique(array_map(strtolower(...), $addresses))));
    }
}
