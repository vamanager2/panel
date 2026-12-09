import React, { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Formik, FormikHelpers } from 'formik';
import { object, ref, string } from 'yup';
import tw from 'twin.macro';
import { format } from 'date-fns';
import LoginFormContainer from '@/components/auth/LoginFormContainer';
import Field from '@/components/elements/Field';
import Button from '@/components/elements/Button';
import Spinner from '@/components/elements/Spinner';
import useFlash from '@/plugins/useFlash';
import { useStoreState } from '@/state/hooks';
import { httpErrorToHuman } from '@/api/http';
import {
    getInvitePreview,
    InvitePreview,
    presetDescriptions,
    presetNames,
    redeemInvite,
    registerWithInvite,
    Registration,
} from '@/api/invites';

const linkStyle = tw`text-xs text-neutral-500 tracking-wide no-underline uppercase hover:text-neutral-600`;

const go = (path: string) => {
    // A full load, so the new session and server list are picked up.
    window.location.assign(path);
};

const Summary = ({ invite }: { invite: InvitePreview }) => (
    <div css={tw`text-sm text-neutral-200 mb-6`}>
        {invite.type === 'server' ? (
            <>
                <p>
                    {invite.invitedBy ? <strong>{invite.invitedBy}</strong> : 'Someone'} invited you to the game server{' '}
                    <strong>{invite.server}</strong> as{' '}
                    <strong>{invite.preset ? presetNames[invite.preset] : 'a subuser'}</strong>.
                </p>
                {invite.preset && <p css={tw`text-neutral-400 mt-2`}>{presetDescriptions[invite.preset]}</p>}
            </>
        ) : (
            <p>
                {invite.invitedBy ? <strong>{invite.invitedBy}</strong> : 'An administrator'} invited you to create{' '}
                {invite.role === 'admin' ? 'an administrator account' : 'an account'} on {invite.appName}.
            </p>
        )}
        {invite.expiresAt && (
            <p css={tw`text-neutral-400 mt-2`}>The invite expires on {format(invite.expiresAt, 'PPp')}.</p>
        )}
    </div>
);

const unusable: Record<string, string> = {
    expired: 'This invite has expired. Ask for a new one.',
    used: 'This invite has already been used. Ask for a new one.',
    revoked: 'This invite was revoked.',
};

const RegisterForm = ({ token, invite }: { token: string; invite: InvitePreview }) => {
    const { clearFlashes, clearAndAddHttpError } = useFlash();

    const submit = (values: Registration, { setSubmitting }: FormikHelpers<Registration>) => {
        clearFlashes();
        registerWithInvite(token, values)
            .then((intended) => go(intended))
            .catch((error) => {
                setSubmitting(false);
                clearAndAddHttpError({ error });
            });
    };

    return (
        <Formik
            onSubmit={submit}
            initialValues={{
                username: '',
                email: invite.email || '',
                nameFirst: '',
                nameLast: '',
                password: '',
                passwordConfirmation: '',
            }}
            validationSchema={object().shape({
                username: string()
                    .matches(/^[a-z0-9]([\w.-]*[a-z0-9])?$/i, 'Letters, numbers, dots, dashes and underscores only.')
                    .max(191)
                    .required('Choose a username.'),
                email: string().email('Enter a valid email address.').required('Enter your email address.'),
                nameFirst: string().max(191).required('Enter your first name.'),
                nameLast: string().max(191).required('Enter your last name.'),
                password: string().min(8, 'Use at least 8 characters.').max(72).required('Choose a password.'),
                passwordConfirmation: string()
                    .oneOf([ref('password')], 'The passwords do not match.')
                    .required('Repeat the password.'),
            })}
        >
            {({ isSubmitting }) => (
                <LoginFormContainer title={'Accept invite'} css={tw`w-full flex`}>
                    <Summary invite={invite} />
                    <p css={tw`text-sm text-neutral-300 mb-4`}>Create your account:</p>
                    <div css={tw`grid grid-cols-2 gap-4`}>
                        <Field light label={'First name'} name={'nameFirst'} disabled={isSubmitting} />
                        <Field light label={'Last name'} name={'nameLast'} disabled={isSubmitting} />
                    </div>
                    <div css={tw`mt-4`}>
                        <Field light label={'Username'} name={'username'} disabled={isSubmitting} />
                    </div>
                    <div css={tw`mt-4`}>
                        <Field
                            light
                            type={'email'}
                            label={'Email'}
                            name={'email'}
                            readOnly={!!invite.email}
                            disabled={isSubmitting}
                            description={invite.email ? 'The invite was sent to this address.' : undefined}
                        />
                    </div>
                    <div css={tw`grid grid-cols-2 gap-4 mt-4`}>
                        <Field light type={'password'} label={'Password'} name={'password'} disabled={isSubmitting} />
                        <Field
                            light
                            type={'password'}
                            label={'Repeat password'}
                            name={'passwordConfirmation'}
                            disabled={isSubmitting}
                        />
                    </div>
                    <div css={tw`mt-6`}>
                        <Button type={'submit'} size={'xlarge'} isLoading={isSubmitting} disabled={isSubmitting}>
                            Create account
                        </Button>
                    </div>
                    {invite.type === 'server' && (
                        <div css={tw`mt-6 text-center`}>
                            <Link to={'/auth/login'} css={linkStyle}>
                                I already have an account: log in
                            </Link>
                        </div>
                    )}
                </LoginFormContainer>
            )}
        </Formik>
    );
};

const JoinForm = ({ token, invite }: { token: string; invite: InvitePreview }) => {
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const username = useStoreState((state) => state.user.data?.username);

    const submit = (_: Record<string, never>, { setSubmitting }: FormikHelpers<Record<string, never>>) => {
        clearFlashes();
        redeemInvite(token)
            .then((server) => go(`/server/${server}`))
            .catch((error) => {
                setSubmitting(false);
                clearAndAddHttpError({ error });
            });
    };

    return (
        <Formik onSubmit={submit} initialValues={{} as Record<string, never>}>
            {({ isSubmitting }) => (
                <LoginFormContainer title={'Accept invite'} css={tw`w-full flex`}>
                    <Summary invite={invite} />
                    <p css={tw`text-sm text-neutral-300 mb-6`}>
                        You are signed in as <strong>{username}</strong>.
                    </p>
                    <Button type={'submit'} size={'xlarge'} isLoading={isSubmitting} disabled={isSubmitting}>
                        Join {invite.server}
                    </Button>
                    <div css={tw`mt-6 text-center`}>
                        <Link to={'/'} css={linkStyle}>
                            Not now
                        </Link>
                    </div>
                </LoginFormContainer>
            )}
        </Formik>
    );
};

const Message = ({ title, children }: { title: string; children: React.ReactNode }) => (
    <Formik onSubmit={() => undefined} initialValues={{}}>
        <LoginFormContainer title={title} css={tw`w-full flex`}>
            <div css={tw`text-sm text-neutral-200`}>{children}</div>
            <div css={tw`mt-6 text-center`}>
                <a href={'/'} css={linkStyle}>
                    Go to the Panel
                </a>
            </div>
        </LoginFormContainer>
    </Formik>
);

export default () => {
    const { token } = useParams<{ token: string }>();
    const signedIn = useStoreState((state) => !!state.user.data?.uuid);
    const [invite, setInvite] = useState<InvitePreview | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        getInvitePreview(token)
            .then(setInvite)
            .catch((e) =>
                setError(e?.response?.status === 404 ? 'This invite link is not valid.' : httpErrorToHuman(e))
            );
    }, [token]);

    let content: React.ReactNode;
    if (error) {
        content = <Message title={'Invite'}>{error}</Message>;
    } else if (!invite) {
        content = <Spinner centered size={'large'} />;
    } else if (invite.status !== 'active') {
        content = <Message title={'Invite'}>{unusable[invite.status] || 'This invite cannot be used.'}</Message>;
    } else if (signedIn && invite.type === 'panel') {
        content = (
            <Message title={'Invite'}>
                This invite is for creating a new account, and you are already signed in. Sign out first to create
                another account.
            </Message>
        );
    } else if (signedIn) {
        content = <JoinForm token={token} invite={invite} />;
    } else {
        content = <RegisterForm token={token} invite={invite} />;
    }

    return <div className={'pt-8 xl:pt-32'}>{content}</div>;
};
