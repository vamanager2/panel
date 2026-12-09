import React, { useEffect, useMemo, useState } from 'react';
import tw from 'twin.macro';
import { Field, Form, Formik, FormikHelpers } from 'formik';
import { object, string } from 'yup';
import { useLocation } from 'react-router-dom';
import { formatDistanceToNow } from 'date-fns';
import copy from 'copy-to-clipboard';
import PageContentBlock from '@/components/elements/PageContentBlock';
import ContentBox from '@/components/elements/ContentBox';
import GreyRowBox from '@/components/elements/GreyRowBox';
import FlashMessageRender from '@/components/FlashMessageRender';
import FormikFieldWrapper from '@/components/elements/FormikFieldWrapper';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import Input from '@/components/elements/Input';
import Select from '@/components/elements/Select';
import Button from '@/components/elements/Button';
import StatusLight from '@/components/elements/StatusLight';
import { Dialog } from '@/components/elements/dialog';
import Code from '@/components/elements/Code';
import { useFlashKey } from '@/plugins/useFlash';
import {
    createInvite,
    Invite,
    InviteList,
    InvitePreset,
    InviteRole,
    InviteType,
    presetDescriptions,
    presetNames,
    revokeInvite,
    useInvites,
} from '@/api/invites';

const EXPIRY_OPTIONS: [string, string][] = [
    ['1', '1 hour'],
    ['24', '1 day'],
    ['168', '7 days'],
    ['720', '30 days'],
    ['', 'Never'],
];

const USES_OPTIONS: [string, string][] = [
    ['1', '1 person'],
    ['5', '5 people'],
    ['10', '10 people'],
    ['25', '25 people'],
    ['', 'Unlimited'],
];

interface Values {
    type: InviteType;
    server: string;
    preset: InvitePreset;
    role: InviteRole;
    email: string;
    maxUses: string;
    expiresInHours: string;
}

const statusLabel: Record<Invite['status'], string> = {
    active: 'Active',
    expired: 'Expired',
    used: 'Used up',
    revoked: 'Revoked',
};

const describe = (invite: Invite): string => {
    const parts = [
        invite.maxUses ? `${invite.uses}/${invite.maxUses} used` : `${invite.uses} used`,
        invite.email && `for ${invite.email}`,
        invite.status === 'active' && invite.expiresAt
            ? `expires ${formatDistanceToNow(invite.expiresAt, { addSuffix: true })}`
            : invite.status === 'active'
            ? 'never expires'
            : null,
        invite.createdBy && `by ${invite.createdBy}`,
        `created ${formatDistanceToNow(invite.createdAt, { addSuffix: true })}`,
    ];

    return parts.filter(Boolean).join(' · ');
};

const CreatedLink = ({ url, email, onDone }: { url: string; email: string | null; onDone: () => void }) => {
    const [copied, setCopied] = useState(false);

    return (
        <div>
            <p css={tw`text-sm text-neutral-200 mb-3`}>
                {email ? (
                    <>
                        The invite was emailed to <Code>{email}</Code>. You can also send the link yourself:
                    </>
                ) : (
                    'Send this link to the people you invite.'
                )}
            </p>
            <Input readOnly value={url} onFocus={(e) => e.currentTarget.select()} css={tw`font-mono`} />
            <p css={tw`text-xs text-neutral-400 mt-2`}>
                Copy it now: for safety the link is not shown again. You can always revoke it below.
            </p>
            <div css={tw`flex justify-end gap-2 mt-4`}>
                <Button
                    type={'button'}
                    onClick={() => {
                        copy(url);
                        setCopied(true);
                    }}
                >
                    {copied ? 'Copied' : 'Copy link'}
                </Button>
                <Button type={'button'} color={'grey'} isSecondary onClick={onDone}>
                    New invite
                </Button>
            </div>
        </div>
    );
};

const CreateInviteForm = ({ list, onCreated }: { list: InviteList; onCreated: () => void }) => {
    const { clearAndAddHttpError } = useFlashKey('invites');
    const { search } = useLocation();
    const [created, setCreated] = useState<{ url: string; email: string | null } | null>(null);
    const wantedServer = new URLSearchParams(search).get('server');

    const initial: Values = {
        type: list.servers.length > 0 || !list.canInviteToPanel ? 'server' : 'panel',
        server:
            list.servers.find((s) => s.identifier === wantedServer)?.identifier || list.servers[0]?.identifier || '',
        preset: 'operator',
        role: 'user',
        email: '',
        maxUses: '1',
        expiresInHours: '168',
    };

    const submit = (values: Values, { setSubmitting, resetForm }: FormikHelpers<Values>) => {
        clearAndAddHttpError();
        createInvite({
            type: values.type,
            server: values.server,
            preset: values.preset,
            role: values.role,
            email: values.email.trim(),
            maxUses: values.maxUses ? Number(values.maxUses) : null,
            expiresInHours: values.expiresInHours ? Number(values.expiresInHours) : null,
        })
            .then(({ url }) => {
                setCreated({ url, email: values.email.trim() || null });
                resetForm();
                onCreated();
            })
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setSubmitting(false));
    };

    if (created) {
        return <CreatedLink url={created.url} email={created.email} onDone={() => setCreated(null)} />;
    }

    if (list.servers.length === 0 && !list.canInviteToPanel) {
        return (
            <p css={tw`text-sm text-neutral-300`}>
                You can invite people to servers you own. You do not own any servers yet.
            </p>
        );
    }

    return (
        <Formik
            onSubmit={submit}
            initialValues={initial}
            validationSchema={object().shape({
                email: string().trim().email('Enter a valid email address, or leave it empty.'),
            })}
        >
            {({ isSubmitting, values }) => (
                <Form>
                    <SpinnerOverlay visible={isSubmitting} />
                    {list.canInviteToPanel && (
                        <FormikFieldWrapper label={'Invite to'} name={'type'} css={tw`mb-5`}>
                            <Field as={Select} name={'type'}>
                                {list.servers.length > 0 && <option value={'server'}>A server (as a subuser)</option>}
                                <option value={'panel'}>This Panel (create an account)</option>
                            </Field>
                        </FormikFieldWrapper>
                    )}
                    {values.type === 'server' ? (
                        <>
                            <FormikFieldWrapper label={'Server'} name={'server'} css={tw`mb-5`}>
                                <Field as={Select} name={'server'}>
                                    {list.servers.map((s) => (
                                        <option key={s.identifier} value={s.identifier}>
                                            {s.name}
                                        </option>
                                    ))}
                                </Field>
                            </FormikFieldWrapper>
                            <FormikFieldWrapper
                                label={'They can'}
                                name={'preset'}
                                description={presetDescriptions[values.preset]}
                                css={tw`mb-5`}
                            >
                                <Field as={Select} name={'preset'}>
                                    {(Object.keys(presetNames) as InvitePreset[]).map((p) => (
                                        <option key={p} value={p}>
                                            {presetNames[p]}
                                        </option>
                                    ))}
                                </Field>
                            </FormikFieldWrapper>
                        </>
                    ) : (
                        <FormikFieldWrapper
                            label={'New users are'}
                            name={'role'}
                            description={
                                values.role === 'admin'
                                    ? 'Administrators can manage everything on this Panel.'
                                    : 'Regular users; they see the servers they own or are invited to.'
                            }
                            css={tw`mb-5`}
                        >
                            <Field as={Select} name={'role'}>
                                <option value={'user'}>Users</option>
                                <option value={'admin'}>Administrators</option>
                            </Field>
                        </FormikFieldWrapper>
                    )}
                    <FormikFieldWrapper
                        label={'Email (optional)'}
                        name={'email'}
                        description={'Sends the link by email. Only this address can use it, once.'}
                        css={tw`mb-5`}
                    >
                        <Field as={Input} name={'email'} type={'email'} placeholder={'friend@example.com'} />
                    </FormikFieldWrapper>
                    <div css={tw`grid grid-cols-2 gap-4`}>
                        {!values.email.trim() && (
                            <FormikFieldWrapper label={'Can be used by'} name={'maxUses'}>
                                <Field as={Select} name={'maxUses'}>
                                    {USES_OPTIONS.map(([v, label]) => (
                                        <option key={label} value={v}>
                                            {label}
                                        </option>
                                    ))}
                                </Field>
                            </FormikFieldWrapper>
                        )}
                        <FormikFieldWrapper label={'Expires after'} name={'expiresInHours'}>
                            <Field as={Select} name={'expiresInHours'}>
                                {EXPIRY_OPTIONS.map(([v, label]) => (
                                    <option key={label} value={v}>
                                        {label}
                                    </option>
                                ))}
                            </Field>
                        </FormikFieldWrapper>
                    </div>
                    <div css={tw`flex justify-end mt-6`}>
                        <Button type={'submit'}>{values.email.trim() ? 'Send invite' : 'Create link'}</Button>
                    </div>
                </Form>
            )}
        </Formik>
    );
};

const InviteRow = ({ invite, onRevoke }: { invite: Invite; onRevoke: () => void }) => {
    const [confirm, setConfirm] = useState(false);
    const title =
        invite.type === 'server'
            ? `${invite.server?.name ?? 'Deleted server'} · ${invite.preset ? presetNames[invite.preset] : ''}`
            : `Panel account · ${invite.role === 'admin' ? 'Administrator' : 'User'}`;

    return (
        <GreyRowBox css={tw`flex items-center gap-4`}>
            <Dialog.Confirm
                open={confirm}
                title={'Revoke invite'}
                confirm={'Revoke'}
                onConfirmed={() => {
                    setConfirm(false);
                    onRevoke();
                }}
                onClose={() => setConfirm(false)}
            >
                The link stops working right away. People who already joined keep their access.
            </Dialog.Confirm>
            <StatusLight
                status={invite.status === 'active' ? 'running' : 'offline'}
                size={18}
                label={statusLabel[invite.status]}
            />
            <div css={tw`flex-1 min-w-0`}>
                <p css={tw`font-header text-base truncate`}>{title}</p>
                <p css={tw`text-xs text-neutral-300 mt-1`}>
                    {statusLabel[invite.status]} · {describe(invite)}
                </p>
            </div>
            {invite.status === 'active' && (
                <Button size={'xsmall'} color={'red'} isSecondary onClick={() => setConfirm(true)}>
                    Revoke
                </Button>
            )}
        </GreyRowBox>
    );
};

export default () => {
    const { clearAndAddHttpError } = useFlashKey('invites');
    const { data, error, mutate } = useInvites({ revalidateOnFocus: true });

    useEffect(() => {
        if (error) clearAndAddHttpError(error);
    }, [error]);

    const [active, past] = useMemo(() => {
        const all = data?.invites || [];

        return [all.filter((i) => i.status === 'active'), all.filter((i) => i.status !== 'active')];
    }, [data]);

    const revoke = (uuid: string) => {
        clearAndAddHttpError();
        revokeInvite(uuid)
            .then(() => mutate())
            .catch((e) => clearAndAddHttpError(e));
    };

    return (
        <PageContentBlock title={'Invites'}>
            <FlashMessageRender byKey={'invites'} css={tw`mb-4`} />
            <div css={tw`md:flex flex-nowrap gap-8 my-10`}>
                <ContentBox title={'Invite someone'} css={tw`flex-none w-full md:w-5/12 mb-8 md:mb-0`}>
                    {data ? <CreateInviteForm list={data} onCreated={() => mutate()} /> : <SpinnerOverlay visible />}
                </ContentBox>
                <div css={tw`flex-1 min-w-0`}>
                    <ContentBox title={'Active invites'}>
                        <SpinnerOverlay visible={!data && !error} />
                        {data && active.length === 0 && (
                            <p css={tw`text-center text-sm text-neutral-300 py-6`}>No active invites.</p>
                        )}
                        <div css={tw`space-y-2`}>
                            {active.map((invite) => (
                                <InviteRow key={invite.uuid} invite={invite} onRevoke={() => revoke(invite.uuid)} />
                            ))}
                        </div>
                    </ContentBox>
                    {past.length > 0 && (
                        <ContentBox title={'Expired, used and revoked'} css={tw`mt-8`}>
                            <div css={tw`space-y-2`}>
                                {past.map((invite) => (
                                    <InviteRow key={invite.uuid} invite={invite} onRevoke={() => revoke(invite.uuid)} />
                                ))}
                            </div>
                        </ContentBox>
                    )}
                </div>
            </div>
        </PageContentBlock>
    );
};
