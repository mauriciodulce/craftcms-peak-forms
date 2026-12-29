<?php

namespace MauricioDulce\PeakForms;

use CraftCms\Cms\User\Contracts\CraftUser;
use Illuminate\Support\Facades\Gate;
use MauricioDulce\PeakForms\Elements\Submission;
use MauricioDulce\PeakForms\Models\Form;

use function CraftCms\Cms\currentUser;

final class FormAccess
{
    public const string EVERY_FORM = 'all';

    public static function permission(string $form): string
    {
        return Submission::permission("form:{$form}");
    }

    /** The submissions of a deleted form are only for those who may see every form. */
    public static function allows(CraftUser $user, string $formUid): bool
    {
        $uids = self::formUids($user);

        return $uids === null || in_array($formUid, $uids, true);
    }

    /** If the signed-in person can open the submissions of a form. */
    public static function canRead(string $formUid): bool
    {
        $user = currentUser();

        return $user !== null && Gate::forUser($user)->check(Submission::permission('view')) && self::allows($user, $formUid);
    }

    /** @return list<string>|null The forms the signed-in person is limited to in the control panel, if any. */
    public static function limit(): ?array
    {
        $user = request()->isCpRequest() ? currentUser() : null;

        return $user === null ? null : self::formUids($user);
    }

    /** @return list<string>|null */
    private static function formUids(CraftUser $user): ?array
    {
        $gate = Gate::forUser($user);

        if ($gate->check(self::permission(self::EVERY_FORM))) {
            return null;
        }

        return array_values(array_filter(
            app(Forms::class)->all()->map(fn (Form $form): string => $form->uid)->all(),
            fn (string $uid): bool => $gate->check(self::permission($uid)),
        ));
    }
}
