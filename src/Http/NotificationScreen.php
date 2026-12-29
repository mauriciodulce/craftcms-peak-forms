<?php

namespace MauricioDulce\PeakForms\Http;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Controls\Textarea;
use CraftCms\Cms\Ui\Nodes\Button;
use CraftCms\Cms\Ui\Nodes\Callout;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Form;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\HiddenField;
use CraftCms\Cms\Ui\Nodes\Separator;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use MauricioDulce\PeakForms\FormAccess;
use MauricioDulce\PeakForms\Models\Notification;

final class NotificationScreen
{
    public const string RESTRICTED = 'Each email has the address of the visitor, and you cannot see the submissions of this form. To change the recipients or turn the notification on, first choose another option in “Replies go to”, or ask somebody who can see them.';

    /** The person must not choose who gets the address of the visitor. */
    public static function isRestricted(Notification $notification): bool
    {
        return $notification->exists && $notification->sendsVisitorAddress() && ! FormAccess::canRead($notification->formUid);
    }

    public static function make(Notification $notification, string $formName): CpScreenResponse
    {
        $handle = 'craftcms-peak-forms';

        return new CpScreenResponse()
            ->title($notification->exists ? $notification->name : "New notification: {$formName}")
            ->addCrumb('Forms', $handle)
            ->addCrumb('Notifications', "{$handle}/notifications")
            ->action("{$handle}/notifications/save")
            ->ui(self::ui($notification, $formName), new UiContext(values: [
                ...$notification->only(['id', 'formUid', 'name', 'enabled', 'subject', 'replyTo', 'replyToAddress', 'text']),
                'recipients' => implode("\n", $notification->recipients),
            ]));
    }

    private static function ui(Notification $notification, string $formName): Ui
    {
        $canRead = FormAccess::canRead($notification->formUid);

        return Ui::make([
            ...self::isRestricted($notification) ? [Callout::make('restricted', self::RESTRICTED)] : [],
            HiddenField::make('id'),
            HiddenField::make('formUid'),
            Field::make('Name', Text::make('name')->maxLength(255))
                ->instructions("Only for this list. It belongs to the form “{$formName}”.")
                ->required(),
            Field::make('Enabled', Lightswitch::make('enabled')),
            Field::make('Recipients', Textarea::make('recipients')->rows(4))
                ->instructions('One email address on each line. They all get the same email and see each other’s address.')
                ->required(),
            Field::make('Subject', Text::make('subject')->maxLength(200))
                ->instructions('The same in every email. It cannot include answers.')
                ->required(),
            Field::make('Text', Textarea::make('text')->rows(4)->maxLength(2000))
                ->instructions('The same in every email, before the name of the form, the date and the link to the submission. The email never includes the answers.'),
            Field::make('Replies go to', Choice::make('replyTo')
                ->options(ReplyToOptions::for($notification))
                ->withoutPlaceholder())
                ->instructions($canRead
                    ? 'To reply to the visitor, their address has to travel in the email, and it stays in the mailbox of every recipient and in the mail provider. That can be protected health information. Leave it off unless you need it.'
                    : 'To send the replies to the visitor, you have to be able to see the submissions of this form.'),
            Field::make('Fixed address for replies', Text::make('replyToAddress')->maxLength(255))
                ->instructions('Only used with “A fixed address”.'),
        ])->when($notification->exists, fn (Ui $ui): Ui => $ui->add(
            Separator::make('test-separator'),
            Heading::make('test-heading', 'Send a test')
                ->description('It uses what is saved, so save your changes first. It goes to all the recipients, also when the notification is off.'),
            Form::make('test', [Button::make('test-submit', 'Send test')->submit()])
                ->action(Url::cpUrl('actions/craftcms-peak-forms/notifications/test'))
                ->params(['id' => $notification->id]),
        ));
    }
}
