<?php

namespace MauricioDulce\PeakForms\View\Components;

use CraftCms\Cms\Cache\CacheDependencyCollector;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\View\Component;
use MauricioDulce\PeakForms\Data\FieldRules;
use MauricioDulce\PeakForms\Data\FormDefinition;
use MauricioDulce\PeakForms\Data\FormField;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Form as FormModel;
use MauricioDulce\PeakForms\Plugin;
use MauricioDulce\PeakForms\View\FieldView;

class Form extends Component
{
    private readonly ?FormDefinition $definition;

    /**
     * @param  FormModel|string|null  $form  The form or its handle.
     * @param  mixed  $answers  What the visitor sent, to fill the form in again.
     * @param  array<string, string>  $fieldErrors  Keyed by field handle.
     */
    public function __construct(
        FormModel|string|null $form = null,
        private readonly ?string $id = null,
        private readonly mixed $answers = null,
        private readonly array $fieldErrors = [],
        private readonly ?string $message = null,
    ) {
        if ($form !== null) {
            $form = is_string($form) ? app(Forms::class)->findByHandle($form) : $form;
            // Also without fields, so that the page is refreshed when it has them.
            app(CacheDependencyCollector::class)->addTags(Forms::cacheTag($form?->uid));
        }

        $this->definition = $form?->exists ? $form->definition() : null;
    }

    public function shouldRender(): bool
    {
        return ($this->definition->layout ?? []) !== [];
    }

    public function render(): View
    {
        /** @var FormDefinition $form */
        $form = $this->definition;
        // Not a count, which would repeat in a cached fragment. No handle has hyphens, so ids of the views do not clash with fields.
        $id = $this->id ?? "form-{$form->handle}-".Str::lower(Str::random(6));
        $plugin = Plugin::getInstance();

        return view('craftcms-peak-forms::form.form', [
            'id' => $id,
            'form' => $form,
            // A relative URL would leave out the folder of the site.
            'action' => parse_url(route('craftcms-peak-forms.submit', $form->uid), PHP_URL_PATH),
            'rows' => array_map(
                fn (array $row): array => array_map(fn (FormField $field): FieldView => $this->field($field, $id), $row),
                $form->rows(),
            ),
            'message' => $this->message,
            'fieldErrors' => $this->fieldErrors,
            'turnstileKey' => $form->turnstile ? $plugin->getSettings()->turnstileSiteKey() : null,
            'stylesheet' => $plugin->asset('css/peak-form.css'),
            'script' => $plugin->asset('js/peak-form.js'),
        ]);
    }

    private function field(FormField $field, string $id): FieldView
    {
        $answers = is_array($this->answers) ? $this->answers : [];

        return new FieldView(
            field: $field,
            id: "{$id}-{$field->handle}",
            value: FieldRules::answer($field, $answers[$field->handle] ?? null),
            error: $this->fieldErrors[$field->handle] ?? null,
        );
    }
}
