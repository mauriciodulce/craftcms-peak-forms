<?php

namespace MauricioDulce\PeakForms;

use CraftCms\Cms\Cache\CacheInvalidator;
use CraftCms\Cms\ProjectConfig\Events\ConfigEvent;
use CraftCms\Cms\ProjectConfig\Events\ProjectConfigRebuilt;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Collection;
use MauricioDulce\PeakForms\Data\FormDefinition;
use MauricioDulce\PeakForms\Data\FormError;
use MauricioDulce\PeakForms\Exceptions\InvalidForm;
use MauricioDulce\PeakForms\Models\Form;

class Forms
{
    public const string CONFIG_PATH = 'peakForms';

    public function __construct(
        private readonly ProjectConfig $projectConfig,
        private readonly CacheInvalidator $cache,
    ) {}

    /** Marks the cached pages that print a form, or that would if there was one with that handle. */
    public static function cacheTag(?string $uid): string
    {
        return $uid === null ? 'peak-form' : "peak-form:{$uid}";
    }

    public static function listen(ProjectConfig $projectConfig): void
    {
        $path = self::CONFIG_PATH.'.{uid}';

        $projectConfig
            ->onAdd($path, fn (ConfigEvent $event) => app(self::class)->handleChangedForm($event))
            ->onUpdate($path, fn (ConfigEvent $event) => app(self::class)->handleChangedForm($event))
            ->onRemove($path, fn (ConfigEvent $event) => app(self::class)->handleRemovedForm($event));
    }

    /** @return Collection<int, Form> */
    public function all(): Collection
    {
        return Form::query()->orderBy('name')->get()->toBase();
    }

    public function find(string $uid): ?Form
    {
        return Form::query()->firstWhere('uid', $uid);
    }

    public function findByHandle(string $handle): ?Form
    {
        return Form::query()->firstWhere('handle', $handle);
    }

    /** @throws InvalidForm */
    public function save(FormDefinition $form): void
    {
        $this->refuseRepeatedHandle($form);
        $this->projectConfig->set(self::CONFIG_PATH.".{$form->uid}", $form->toConfig(), "Save the “{$form->name}” form");
    }

    public function delete(Form $form): void
    {
        $this->projectConfig->remove(self::CONFIG_PATH.".{$form->uid}", "Delete the “{$form->name}” form");
    }

    public function handleChangedForm(ConfigEvent $event): void
    {
        $uid = $event->tokenMatches[0];
        $form = FormDefinition::fromConfig($uid, is_array($event->newValue) ? $event->newValue : []);
        $this->refuseRepeatedHandle($form);

        Form::query()->updateOrCreate(['uid' => $uid], Form::attributesFrom($form));
        $this->cache->invalidateTags([self::cacheTag($uid), self::cacheTag(null)]);
    }

    /** Submissions stay: each one keeps its own snapshot of the form. */
    public function handleRemovedForm(ConfigEvent $event): void
    {
        Form::query()->where('uid', $event->tokenMatches[0])->delete();
        $this->cache->invalidateTags(self::cacheTag($event->tokenMatches[0]));
    }

    public function handleRebuild(ProjectConfigRebuilt $event): void
    {
        $event->config[self::CONFIG_PATH] = $this->all()
            ->mapWithKeys(fn (Form $form): array => [$form->uid => $form->definition()->toConfig()])
            ->all();
    }

    /** Compares with the incoming files, not the table, so two forms can swap handles in one deploy. */
    private function refuseRepeatedHandle(FormDefinition $form): void
    {
        $forms = $this->projectConfig->get(self::CONFIG_PATH, $this->projectConfig->isApplyingExternalChanges());

        foreach (is_array($forms) ? $forms : [] as $uid => $other) {
            if ((string) $uid !== $form->uid && strcasecmp((string) ($other['handle'] ?? ''), $form->handle) === 0) {
                $name = (string) ($other['name'] ?? $uid);

                throw new InvalidForm($form->handle, [
                    new FormError("The handle “{$form->handle}” is also used by the form “{$name}” ({$uid}).", 'handle', null),
                ]);
            }
        }
    }
}
