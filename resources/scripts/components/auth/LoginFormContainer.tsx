import React, { forwardRef } from 'react';
import { Form } from 'formik';
import styled from 'styled-components/macro';
import { breakpoint } from '@/theme';
import FlashMessageRender from '@/components/FlashMessageRender';
import tw from 'twin.macro';
import { stonePanel } from '@/assets/css/blocky';

type Props = React.DetailedHTMLProps<React.FormHTMLAttributes<HTMLFormElement>, HTMLFormElement> & {
    title?: string;
};

const Container = styled.div`
    ${breakpoint('sm')`
        ${tw`w-4/5 mx-auto`}
    `};

    ${breakpoint('md')`
        ${tw`p-10`}
    `};

    ${breakpoint('lg')`
        ${tw`w-3/5`}
    `};

    ${breakpoint('xl')`
        ${tw`w-full`}
        max-width: 700px;
    `};
`;

export default forwardRef<HTMLFormElement, Props>(({ title, ...props }, ref) => (
    <Container>
        {title && <h1 css={tw`text-2xl text-center text-neutral-100 py-4`}>{title}</h1>}
        <FlashMessageRender css={tw`mb-2 px-1`} />
        <Form {...props} ref={ref}>
            <div css={[stonePanel, tw`md:flex md:gap-6 w-full p-6 mx-1`]}>
                <div css={tw`flex-none select-none mb-6 md:mb-0 self-center`}>
                    <img
                        src={'/assets/brand/icon.svg'}
                        alt={'VAManager 2.0'}
                        css={tw`block w-24 md:w-32 mx-auto`}
                        style={{ imageRendering: 'pixelated' }}
                    />
                </div>
                <div css={tw`flex-1`}>{props.children}</div>
            </div>
        </Form>
        <p css={tw`text-center text-neutral-500 text-xs mt-4`}>
            VAManager 2.0 &middot; based on&nbsp;
            <a
                rel={'noopener nofollow noreferrer'}
                href={'https://github.com/pterodactyl/panel'}
                target={'_blank'}
                css={tw`no-underline text-neutral-500 hover:text-neutral-300`}
            >
                Pterodactyl&reg;
            </a>
            &nbsp;(MIT)
        </p>
    </Container>
));
