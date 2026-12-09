import React, { useMemo } from 'react';
import styled from 'styled-components/macro';
import { v4 } from 'uuid';
import tw from 'twin.macro';
import Label from '@/components/elements/Label';
import Input from '@/components/elements/Input';

const ToggleContainer = styled.div`
    ${tw`relative select-none w-12 leading-normal`};

    & > input[type='checkbox'] {
        ${tw`hidden`};

        &:checked + label {
            background-color: rgb(var(--vm-accent-600));
        }

        &:checked + label:before {
            right: 2px;
        }
    }

    /* Square lever: recessed track, bevelled block knob. */
    & > label {
        ${tw`mb-0 block overflow-hidden cursor-pointer h-6`};
        background-color: rgb(var(--vm-neutral-900));
        border: 2px solid rgb(var(--vm-edge));
        border-radius: 0;
        box-shadow: inset 2px 2px 0 0 var(--vm-bevel-lo);
        transition: background-color 75ms linear;

        &::before {
            ${tw`absolute block`};
            width: 1.25rem;
            height: 1rem;
            top: 4px;
            right: calc(50% + 2px);
            background-color: rgb(var(--vm-neutral-200));
            border: 2px solid rgb(var(--vm-edge));
            box-shadow: inset -2px -2px 0 0 var(--vm-bevel-lo);
            content: '';
            transition: right 75ms steps(3);
        }
    }
`;

export interface SwitchProps {
    name: string;
    label?: string;
    description?: string;
    defaultChecked?: boolean;
    readOnly?: boolean;
    onChange?: (e: React.ChangeEvent<HTMLInputElement>) => void;
    children?: React.ReactNode;
}

const Switch = ({ name, label, description, defaultChecked, readOnly, onChange, children }: SwitchProps) => {
    const uuid = useMemo(() => v4(), []);

    return (
        <div css={tw`flex items-center`}>
            <ToggleContainer css={tw`flex-none`}>
                {children || (
                    <Input
                        id={uuid}
                        name={name}
                        type={'checkbox'}
                        onChange={(e) => onChange && onChange(e)}
                        defaultChecked={defaultChecked}
                        disabled={readOnly}
                    />
                )}
                <Label htmlFor={uuid} />
            </ToggleContainer>
            {(label || description) && (
                <div css={tw`ml-4 w-full`}>
                    {label && (
                        <Label css={[tw`cursor-pointer`, !!description && tw`mb-0`]} htmlFor={uuid}>
                            {label}
                        </Label>
                    )}
                    {description && <p css={tw`text-neutral-400 text-sm mt-2`}>{description}</p>}
                </div>
            )}
        </div>
    );
};

export default Switch;
