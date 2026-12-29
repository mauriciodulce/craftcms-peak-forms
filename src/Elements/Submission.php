<?php

namespace MauricioDulce\PeakForms\Elements;

use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Element\Eloquent\EloquentElement;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\FieldLayoutTab;
use CraftCms\Cms\User\Data\Permission;
use CraftCms\Cms\User\Data\PermissionGroup;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Facades\Gate;
use MauricioDulce\PeakForms\AccessLog;
use MauricioDulce\PeakForms\Elements\Actions\RestoreSubmissions;
use MauricioDulce\PeakForms\Enums\AccessAction;
use MauricioDulce\PeakForms\Exporters\SubmissionCsv;
use MauricioDulce\PeakForms\FormAccess;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Models\Submission as SubmissionModel;

/** @extends EloquentElement<SubmissionModel> */
class Submission extends EloquentElement
{
    public static function modelClass(): string
    {
        return SubmissionModel::class;
    }

    public static function displayName(): string
    {
        return 'Form submission';
    }

    public static function refHandle(): string
    {
        return 'peak-form-submission';
    }

    public static function cpIndexUri(): string
    {
        return 'craftcms-peak-forms/submissions';
    }

    /** The plugin's own nav item links to the submissions. */
    public static function cpNavItem(): ?NavItem
    {
        return null;
    }

    public static function find(): SubmissionQuery
    {
        return new SubmissionQuery(static::class);
    }

    /** `$hidden` alone does not cover reference tags, which read any attribute without asking for a permission. */
    public static function modelAttributes(): array
    {
        return array_values(array_diff(parent::modelAttributes(), static::newModel()->getHidden()));
    }

    public static function permissionGroup(): PermissionGroup
    {
        return new PermissionGroup(
            handle: static::permissionNamespace(),
            heading: static::pluralDisplayName(),
            permissions: collect([
                new Permission(
                    key: static::permission('view'),
                    label: 'View form submissions',
                    nested: collect([
                        new Permission(static::permission('export'), 'Export form submissions'),
                        new Permission(static::permission('delete'), 'Delete and restore form submissions'),
                        new Permission(static::permission('log'), 'See who opened, exported or deleted them'),
                        new Permission(FormAccess::permission(FormAccess::EVERY_FORM), 'Those of every form, also deleted ones'),
                        ...app(Forms::class)->all()->map(fn (Form $form): Permission => new Permission(
                            FormAccess::permission($form->uid),
                            "Those of “{$form->name}”",
                        )),
                    ]),
                ),
            ]),
        );
    }

    public function canView(User $user): bool
    {
        return parent::canView($user) && FormAccess::allows($user, $this->getModel()->formUid);
    }

    public function canDelete(User $user): bool
    {
        return parent::canDelete($user) && FormAccess::allows($user, $this->getModel()->formUid);
    }

    /** What a visitor sent is never edited. */
    public function canSave(User $user): bool
    {
        return false;
    }

    public function canDuplicate(User $user): bool
    {
        return false;
    }

    protected function uiLabel(): string
    {
        return "{$this->getModel()->formName} #{$this->id}";
    }

    public function afterDelete(): void
    {
        $action = $this->hardDelete ? AccessAction::Purged : AccessAction::Deleted;
        app(AccessLog::class)->recordOnce($action, (int) $this->id, $this->getModel());

        parent::afterDelete();
    }

    public function afterRestore(): void
    {
        parent::afterRestore();

        app(AccessLog::class)->record(AccessAction::Restored, [(int) $this->id => $this->getModel()]);
    }

    protected static function defineSources(string $context): array
    {
        return [
            ...parent::defineSources($context),
            ...app(Forms::class)->all()
                ->filter(fn (Form $form): bool => in_array($form->uid, FormAccess::limit() ?? [$form->uid], true))
                ->map(fn (Form $form): array => [
                    'key' => "form:{$form->uid}",
                    'label' => $form->name,
                    'criteria' => ['formUid' => $form->uid],
                ]),
        ];
    }

    protected static function defineActions(string $source): array
    {
        return [RestoreSubmissions::class];
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'formName' => ['label' => 'Form'],
            'dateCreated' => ['label' => 'Date sent'],
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['formName', 'dateCreated'];
    }

    protected static function defineSearchableAttributes(): array
    {
        return ['formName'];
    }

    protected static function defineExporters(string $source): array
    {
        return Gate::check(static::permission('export')) ? [SubmissionCsv::class] : [];
    }

    public static function defineFieldLayout(FieldLayout $layout): FieldLayout
    {
        return $layout->tab('Answers', fn (FieldLayoutTab $tab): FieldLayoutTab => $tab->add(new SubmissionAnswers));
    }
}
