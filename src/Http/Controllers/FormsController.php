<?php

namespace MauricioDulce\PeakForms\Http\Controllers;

use CraftCms\Cms\Config\GeneralConfig;
use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Str;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;
use MauricioDulce\PeakForms\Data\FormDefinition;
use MauricioDulce\PeakForms\Enums\Autofill;
use MauricioDulce\PeakForms\Enums\FieldType;
use MauricioDulce\PeakForms\Exceptions\InvalidForm;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Plugin;
use Symfony\Component\HttpFoundation\Response;

use function CraftCms\Cms\currentUser;

class FormsController
{
    use RespondsWithFlash;

    public function __construct(
        private readonly Forms $forms,
        private readonly GeneralConfig $generalConfig,
    ) {}

    public function index(): CpScreenResponse
    {
        $readOnly = $this->isReadOnly();

        $table = Table::make('peak-forms')
            ->columns([
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'handle', 'label' => 'Handle'],
                ['key' => 'fields', 'label' => 'Fields'],
            ])
            ->rows($this->forms->all()->map(fn (Form $form): array => [
                'id' => $form->id,
                'name' => ['label' => $form->name, 'url' => route('craftcms-peak-forms.edit', $form->uid)],
                'handle' => $form->handle,
                'fields' => (string) count($form->fields),
                ...($readOnly ? [] : [
                    '_deleteUrl' => route('craftcms-peak-forms.destroy', $form->uid),
                    '_deleteConfirmMessage' => "Delete the “{$form->name}” form? Its submissions are kept.",
                ]),
            ]))
            ->emptyMessage('No forms yet.')
            ->unless($readOnly, fn (Table $table): Table => $table
                ->createAction('New form', route('craftcms-peak-forms.create'))
                ->deletable());

        return new CpScreenResponse()->title('Forms')->ui(Ui::make([$table]));
    }

    public function create(): CpScreenResponse
    {
        return $this->editScreen(new Form(['name' => '', 'handle' => '', 'fields' => [], 'layout' => []]));
    }

    public function edit(string $uid): CpScreenResponse
    {
        return $this->editScreen($this->findOrFail($uid));
    }

    public function store(Request $request): Response
    {
        $data = $request->validate([
            'uid' => ['nullable', 'uuid'],
            'form' => ['required', 'json'],
        ]);

        $uid = filled($data['uid'] ?? null) ? $this->findOrFail($data['uid'])->uid : Str::uuid()->toString();
        $form = json_decode($data['form'], true);

        try {
            $this->forms->save(FormDefinition::fromConfig($uid, [
                ...$request->only(['name', 'handle', 'button', 'successMessage']),
                'turnstile' => $request->boolean('turnstile'),
                'fields' => $form['fields'] ?? [],
                'layout' => $form['layout'] ?? [],
            ]));
        } catch (InvalidForm $exception) {
            throw ValidationException::withMessages($exception->messages());
        }

        return $this->asSuccess('Form saved.', redirect: route('craftcms-peak-forms.edit', $uid));
    }

    public function destroy(string $uid): Response
    {
        $this->forms->delete($this->findOrFail($uid));

        return $this->asSuccess('Form deleted.');
    }

    private function editScreen(Form $form): CpScreenResponse
    {
        $readOnly = $this->isReadOnly();
        $plugin = Plugin::getInstance();
        $errors = session('errors')?->getBag('default') ?? new MessageBag;

        return new CpScreenResponse()
            ->title($form->exists ? $form->name : 'New form')
            ->addCrumb('Forms', $plugin->handle)
            ->contentHtml(view('craftcms-peak-forms::cp.form', [
                'form' => $form,
                'settings' => [...FormDefinition::DEFAULTS, ...$form->settings ?? []],
                'types' => FieldType::options(),
                'autofills' => Autofill::options(),
                'readOnly' => $readOnly,
                'fieldErrors' => array_map(
                    fn (array $attributes): array => array_map(fn (array $messages): string => $messages[0], $attributes),
                    Arr::undot($errors->getMessages())['fields'] ?? [],
                ),
                'hasTurnstileKeys' => $plugin->getSettings()->hasTurnstileKeys(),
                'script' => $plugin->asset('js/peak-form-editor.js'),
                'editor' => old('form') ?? json_encode([
                    'fields' => (object) $form->fields,
                    'layout' => $form->layout,
                ]),
            ])->render())
            ->when(! $readOnly, fn (CpScreenResponse $screen): CpScreenResponse => $screen->action("{$plugin->handle}/forms/save"));
    }

    private function findOrFail(string $uid): Form
    {
        return $this->forms->find($uid) ?? abort(404, 'Form not found.');
    }

    private function isReadOnly(): bool
    {
        return ! $this->generalConfig->allowAdminChanges || ! currentUser()?->isAdmin();
    }
}
