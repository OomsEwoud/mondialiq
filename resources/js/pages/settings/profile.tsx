import { Form } from '@inertiajs/react';
import ConfirmSocialLinkController from '@/actions/App/Http/Controllers/Settings/ConfirmSocialLinkController';
import EditAccountController from '@/actions/App/Http/Controllers/Settings/EditAccountController';
import InputError from '@/components/forms/input-error';
import PageHead from '@/components/seo/page-head';
import { Button } from '@/components/ui/forms/button';
import { Input } from '@/components/ui/forms/input';
import DeleteUser from '@/components/user/delete-user';
import TwoFactorSettings from '@/components/user/two-factor-settings';
import UpdatePasswordForm from '@/components/user/update-password-form';
import UpdateProfileInformationForm from '@/components/user/update-profile-information-form';
import type { AccountUser } from '@/types';

type Props = {
    pendingGoogleLink: boolean;
    accountUser: AccountUser;
    mustVerifyEmail: boolean;
    status?: string;
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

export default function Profile({
    pendingGoogleLink,
    accountUser,
    mustVerifyEmail,
    status,
    canManageTwoFactor = false,
    requiresConfirmation = false,
    twoFactorEnabled = false,
}: Props) {
    const user = accountUser;
    const isSsoOnly = user.is_sso_only;
    const showTwoFactorSection = canManageTwoFactor && !isSsoOnly;

    return (
        <>
            <PageHead
                title="Instellingen"
                description="Beheer je MondialIQ-profiel en account."
                noIndex
            />

            <div className="min-w-0 space-y-6">
                {pendingGoogleLink && (
                    <Form
                        {...ConfirmSocialLinkController.form()}
                        resetOnError
                        resetOnSuccess
                    >
                        {({ errors, processing }) => (
                            <div className="grid gap-3">
                                <label>
                                    <input
                                        required
                                        type="checkbox"
                                        name="confirm"
                                    />{' '}
                                    Ik wil Google koppelen aan {user.email}
                                </label>
                                <InputError message={errors.confirm} />
                                <label>
                                    Huidig wachtwoord
                                    <Input
                                        required
                                        type="password"
                                        autoComplete="current-password"
                                        name="current_password"
                                    />
                                </label>
                                <InputError message={errors.current_password} />
                                <Button disabled={processing}>
                                    Google koppelen
                                </Button>
                            </div>
                        )}
                    </Form>
                )}
                <UpdateProfileInformationForm
                    user={user}
                    isSsoOnly={isSsoOnly}
                    needsEmailVerification={
                        mustVerifyEmail && user.email_verified_at === null
                    }
                    status={status}
                />

                {!isSsoOnly && (
                    <details className="group border-t border-border-subtle py-5">
                        <summary className="cursor-pointer text-sm font-medium">
                            Wachtwoord wijzigen
                        </summary>
                        <div className="pt-5">
                            <UpdatePasswordForm />
                        </div>
                    </details>
                )}

                {showTwoFactorSection && (
                    <TwoFactorSettings
                        requiresConfirmation={requiresConfirmation}
                        twoFactorEnabled={twoFactorEnabled}
                    />
                )}

                <DeleteUser user={user} />
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: EditAccountController(),
        },
    ],
};
