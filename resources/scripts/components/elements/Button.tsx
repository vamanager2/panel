import React from 'react';
import styled, { css } from 'styled-components/macro';
import tw from 'twin.macro';
import Spinner from '@/components/elements/Spinner';
import { blockButton } from '@/assets/css/blocky';

interface Props {
    isLoading?: boolean;
    size?: 'xsmall' | 'small' | 'large' | 'xlarge';
    color?: 'green' | 'red' | 'primary' | 'grey';
    isSecondary?: boolean;
}

const ButtonStyle = styled.button<Omit<Props, 'isLoading'>>`
    ${blockButton};
    ${tw`inline-block p-2 text-sm`};

    ${(props) =>
        ((!props.isSecondary && !props.color) || props.color === 'primary') &&
        css`
            background-color: rgb(var(--vm-accent-600));
            color: rgb(var(--vm-accent-50));

            &:hover:not(:disabled) {
                background-color: rgb(var(--vm-accent-500));
            }
        `};

    ${(props) =>
        props.color === 'grey' &&
        css`
            background-color: rgb(var(--vm-neutral-bg-500));
            color: rgb(var(--vm-neutral-50));

            &:hover:not(:disabled) {
                background-color: rgb(var(--vm-neutral-bg-400));
            }
        `};

    ${(props) =>
        props.color === 'green' &&
        css`
            background-color: rgb(var(--vm-success));
            color: rgb(var(--vm-accent-50));

            &:hover:not(:disabled) {
                filter: brightness(1.08);
            }
        `};

    ${(props) =>
        props.color === 'red' &&
        css`
            background-color: rgb(var(--vm-danger));
            color: rgb(var(--vm-danger-fg));

            &:hover:not(:disabled) {
                filter: brightness(1.08);
            }
        `};

    ${(props) => props.size === 'xsmall' && tw`px-2 py-1 text-xs`};
    ${(props) => (!props.size || props.size === 'small') && tw`px-4 py-2`};
    ${(props) => props.size === 'large' && tw`p-4 text-sm`};
    ${(props) => props.size === 'xlarge' && tw`p-4 w-full`};

    ${(props) =>
        props.isSecondary &&
        css<Props>`
            background-color: transparent;
            box-shadow: none;
            border-color: rgb(var(--vm-neutral-bg-500));
            color: rgb(var(--vm-neutral-200));

            &:hover:not(:disabled) {
                border-color: rgb(var(--vm-edge));
                color: rgb(var(--vm-neutral-100));
                background-color: rgb(var(--vm-neutral-bg-500));
                ${(props) =>
                    props.color === 'red' &&
                    css`
                        background-color: rgb(var(--vm-danger));
                        color: rgb(var(--vm-danger-fg));
                    `};
                ${(props) =>
                    (props.color === 'primary' || props.color === 'green') &&
                    css`
                        background-color: rgb(var(--vm-accent-600));
                        color: rgb(var(--vm-accent-50));
                    `};
            }
        `};
`;

type ComponentProps = Omit<JSX.IntrinsicElements['button'], 'ref' | keyof Props> & Props;

const Button: React.FC<ComponentProps> = ({ children, isLoading, ...props }) => (
    <ButtonStyle {...props}>
        {isLoading && (
            <div css={tw`flex absolute justify-center items-center w-full h-full left-0 top-0`}>
                <Spinner size={'small'} />
            </div>
        )}
        <span css={isLoading ? tw`text-transparent` : undefined}>{children}</span>
    </ButtonStyle>
);

type LinkProps = Omit<JSX.IntrinsicElements['a'], 'ref' | keyof Props> & Props;

const LinkButton: React.FC<LinkProps> = (props) => <ButtonStyle as={'a'} {...props} />;

export { LinkButton, ButtonStyle };
export default Button;
