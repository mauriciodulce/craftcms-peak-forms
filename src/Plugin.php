<?php

namespace MauricioDulce\PeakForms;

use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\GarbageCollection\Events\RunningGarbageCollection;
use CraftCms\Cms\Plugin\Plugin as BasePlugin;
use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\ProjectConfig\Events\ProjectConfigRebuilt;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\User\Data\Permission;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use MauricioDulce\PeakForms\Elements\Submission;
use MauricioDulce\PeakForms\Enums\IpMode;
use MauricioDulce\PeakForms\Exceptions\SubmissionsRemain;
use MauricioDulce\PeakForms\Fields\Form as FormField;
use MauricioDulce\PeakForms\Models\Notification;
use MauricioDulce\PeakForms\Models\Submission as SubmissionModel;
use MauricioDulce\PeakForms\Support\SubmissionLimit;

use function CraftCms\Cms\currentUser;

/** @method Settings getSettings() */
class Plugin extends BasePlugin
{
    public bool $hasCpSection = true;

    public bool $hasCpSettings = true;

    public bool $hasReadOnlyCpSettings = true;

    protected array $events = [
        RunningGarbageCollection::class => PurgeExpiredSubmissions::class,
    ];

    protected array $elementTypes = [
        Submission::class,
    ];

    protected array $fieldTypes = [
        FormField::class,
    ];

    private readonly string $assetVersion;

    /** @param Application $app */
    public function __construct($app)
    {
        parent::__construct($app);

        $files = File::glob(__DIR__.'/../resources/{css,js}/*', GLOB_BRACE);
        $this->assetVersion = substr(hash('xxh128', implode('', array_map(File::get(...), $files))), 0, 8);
        $this->publishables = [
            __DIR__.'/../resources/css' => "{$this->assetVersion}/css",
            __DIR__.'/../resources/js' => "{$this->assetVersion}/js",
        ];
    }

    /** The modules import each other by relative paths, so the whole folder changes its name with them. */
    public function asset(string $path): string
    {
        return parent::asset("{$this->assetVersion}/{$path}");
    }

    public function boot(ProjectConfig $projectConfig): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'craftcms-peak-forms');

        $this->publishes([
            __DIR__.'/../resources/views/form' => resource_path('views/vendor/craftcms-peak-forms/form'),
        ], 'craftcms-peak-forms-views');

        $this->publishes([
            __DIR__.'/../resources/views/mail' => resource_path('views/vendor/craftcms-peak-forms/mail'),
        ], 'craftcms-peak-forms-mail');

        Blade::componentNamespace('MauricioDulce\\PeakForms\\View\\Components', 'craftcms-peak-forms');
        RateLimiter::for(SubmissionLimit::NAME, SubmissionLimit::for(...));

        Forms::listen($projectConfig);
        Event::listen(fn (ProjectConfigRebuilt $event) => app(Forms::class)->handleRebuild($event));
    }

    public function getCpNavItem(): NavItem
    {
        $user = currentUser();
        $subnav = [new NavItem()->label('Forms')->href($this->handle)];

        if ($user !== null && Submission::canViewIndex($user)) {
            $subnav[] = new NavItem()->label('Submissions')->href(Submission::cpIndexUri());
        }

        if (Gate::check(Notification::PERMISSION)) {
            $subnav[] = new NavItem()->label('Notifications')->href("{$this->handle}/notifications");
        }

        if (Gate::check(Submission::permission('log'))) {
            $subnav[] = new NavItem()->label('Access log')->href("{$this->handle}/log");
        }

        return new NavItem()
            ->label('Forms')
            ->href($this->handle)
            ->icon('clipboard-list')
            ->subnav($subnav);
    }

    protected function getPermissions(): array
    {
        return [new Permission(
            Notification::PERMISSION,
            'Manage notifications',
            'Of every form. To send the visitor’s address in the emails, they also have to see the submissions of that form.',
        )];
    }

    protected static function createSettings(): PluginSettings
    {
        return new Settings;
    }

    public function settingsUi(UiContext $context = new UiContext): Ui
    {
        return Ui::make([
            Field::make('Visitor IP address', Choice::make('ipMode')
                ->options(array_map(
                    fn (IpMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
                    IpMode::cases(),
                ))
                ->withoutPlaceholder())
                ->instructions('Anonymized addresses lose the last octet of IPv4 and all but the first 48 bits of IPv6 before they are saved.'),
            Field::make('Days to keep submissions', Number::make('retentionDays')->min(0))
                ->instructions('Older ones are deleted permanently. 0 keeps them all.'),
        ]);
    }

    /** Craft does not boot a plugin in the process that installs it, and `craft:up` applies the forms in that same process. */
    protected function afterInstall(): void
    {
        Forms::listen(app(ProjectConfig::class));
    }

    protected function beforeUninstall(): void
    {
        $submissions = SubmissionModel::query()->withoutGlobalScopes()->count();
        throw_if($submissions > 0, new SubmissionsRemain($submissions));

        app(ProjectConfig::class)->remove(Forms::CONFIG_PATH);
    }
}
