<?php

namespace MauricioDulce\PeakForms\Fields;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Field\Contracts\InputSchemaFieldInterface;
use CraftCms\Cms\Field\Field;
use CraftCms\Cms\Field\FieldContext;
use CraftCms\Cms\Support\Query;
use CraftCms\Cms\Ui\Contracts\Control;
use CraftCms\Cms\Ui\Controls\Choice;
use GraphQL\Type\Definition\Type;
use MauricioDulce\PeakForms\Forms;
use MauricioDulce\PeakForms\Models\Form as FormModel;

/** Stores the UID of a form, which is the same in every environment. */
class Form extends Field implements InputSchemaFieldInterface
{
    public static function displayName(): string
    {
        return 'Form';
    }

    public static function icon(): string
    {
        return 'clipboard-list';
    }

    public static function phpType(): string
    {
        return sprintf('\\%s|null', FormModel::class);
    }

    public static function dbType(): string
    {
        return Query::TYPE_STRING;
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): ?FormModel
    {
        return match (true) {
            $value instanceof FormModel => $value,
            is_string($value) && $value !== '' => app(Forms::class)->find($value) ?? FormModel::missing($value),
            default => null,
        };
    }

    public function serializeValue(mixed $value, ?ElementInterface $element = null): ?string
    {
        return $value instanceof FormModel ? $value->uid : null;
    }

    public function uiControl(FieldContext $context): Control
    {
        $value = $context->value;
        $forms = array_values(app(Forms::class)->all()->all());
        $missing = $value instanceof FormModel && ! $value->exists ? [$value] : [];

        return Choice::make($context->path)
            ->options(array_map(fn (FormModel $form): array => [
                'value' => $form->uid,
                'label' => $form->exists ? $form->name : 'A form that does not exist now',
            ], [...$forms, ...$missing]))
            ->placeholder('No form')
            ->value($this->serializeValue($value, $context->element));
    }

    protected function searchKeywords(mixed $value, ElementInterface $element): string
    {
        return $value instanceof FormModel && $value->exists ? $value->name : '';
    }

    public function getContentGqlType(): Type|array
    {
        return [
            'name' => $this->handle,
            'type' => Type::string(),
            'resolve' => fn (ElementInterface $element): ?string => $this->serializeValue($element->getFieldValue((string) $this->handle)),
        ];
    }

    /** @return array<string, mixed> */
    public function getInputSchema(): array
    {
        return [
            'type' => ['string', 'null'],
            'description' => 'The UID of a form',
            'enum' => [...app(Forms::class)->all()->map(fn (FormModel $form): string => $form->uid)->all(), null],
        ];
    }
}
