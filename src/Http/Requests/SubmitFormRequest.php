<?php

namespace MauricioDulce\PeakForms\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use MauricioDulce\PeakForms\Data\FieldRules;
use MauricioDulce\PeakForms\Data\FormField;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Http\FormReply;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Support\Turnstile;

class SubmitFormRequest extends FormRequest
{
    public const string HONEYPOT = 'leave_empty';

    /** The key of errors about the whole form, which no field can use because theirs start with `answers.`. */
    private const string FORM = 'form';

    /** @var list<FormField> */
    private array $fields;

    private Form $form;

    public function form(): Form
    {
        return $this->form ??= app(Forms::class)->find((string) $this->route('uid')) ?? abort(404);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        abort_if($this->fields() === [], 404);

        return array_merge(...array_map(FieldRules::for(...), $this->fields()));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return FieldRules::messages();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return array_column(array_map(
            fn (FormField $field): array => ["answers.{$field->handle}", $field->label],
            $this->fields(),
        ), 1, 0);
    }

    /** @return list<callable> */
    public function after(Turnstile $turnstile): array
    {
        return $this->isPrecognitive() ? [] : [function (Validator $validator) use ($turnstile): void {
            if (filled($this->input(self::HONEYPOT))) {
                $validator->errors()->add(self::FORM, __('Your message was not sent. Please try again.'));
            } elseif ($validator->errors()->isEmpty()
                && $this->form()->definition()->turnstile
                // Last, because Cloudflare accepts each token only once.
                && ! $turnstile->passes($this->input(Turnstile::INPUT))) {
                $validator->errors()->add(self::FORM, __('We could not check that you are not a robot. Please try again.'));
            }
        }];
    }

    /** @return array<string, string|bool|list<string>|null> Keyed by field handle. */
    public function answers(): array
    {
        $answers = $this->validated('answers', []);

        return array_column(array_map(
            fn (FormField $field): array => [$field->handle, FieldRules::answer($field, $answers[$field->handle] ?? null)],
            $this->fields(),
        ), 1, 0);
    }

    protected function failedValidation(Validator $validator): never
    {
        $bag = $validator->errors();
        $errors = [];

        foreach ($this->fields() as $field) {
            $errors[$field->handle] = $bag->first("answers.{$field->handle}");
        }

        $errors = array_filter($errors);
        $message = $bag->first(self::FORM) ?: trans_choice(
            '{1} Please correct the answer below.|[2,*] Please correct the :count answers below.', count($errors),
        );

        throw new HttpResponseException(FormReply::refused($this, $this->form(), $message, $errors));
    }

    /** @return list<FormField> */
    private function fields(): array
    {
        return $this->fields ??= $this->form()->definition()->orderedFields();
    }
}
