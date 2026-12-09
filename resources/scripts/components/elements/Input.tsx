import styled, { css } from 'styled-components/macro';
import tw from 'twin.macro';

export interface Props {
    isLight?: boolean;
    hasError?: boolean;
}

// Kept for API compatibility: inputs now use the same recessed style on every surface.
const light = css<Props>``;

// Pixel check mark (crisp at 16px) drawn in the accent foreground colour.
const PIXEL_CHECK =
    "url(\"data:image/svg+xml,%3csvg viewBox='0 0 8 8' xmlns='http://www.w3.org/2000/svg' shape-rendering='crispEdges'%3e%3cpath fill='white' d='M6 1h1v2H6zM5 3h1v1H5zM4 4h1v1H4zM1 3h1v1H1zM2 4h1v1H2zM3 5h1v1H3z'/%3e%3c/svg%3e\")";

const checkboxStyle = css<Props>`
    ${tw`cursor-pointer appearance-none inline-block align-middle select-none flex-shrink-0 w-4 h-4`};
    background-color: rgb(var(--vm-neutral-900));
    border: 2px solid rgb(var(--vm-neutral-bg-400));
    border-radius: 0;
    color-adjust: exact;
    background-origin: border-box;
    transition: background-color 75ms linear;

    &:checked {
        ${tw`bg-no-repeat bg-center`};
        border-color: rgb(var(--vm-edge));
        background-color: rgb(var(--vm-accent-600));
        background-image: ${PIXEL_CHECK};
        background-size: 100% 100%;
        image-rendering: pixelated;
    }

    &:focus-visible {
        outline: 2px solid rgb(var(--vm-accent-400));
        outline-offset: 2px;
    }
`;

const inputStyle = css<Props>`
    // Reset to normal styling.
    resize: none;
    ${tw`appearance-none outline-none w-full min-w-0`};
    ${tw`p-3 text-sm text-neutral-200 focus:ring-0`};
    background-color: rgb(var(--vm-neutral-900));
    border: 2px solid rgb(var(--vm-edge));
    border-radius: 0;
    box-shadow: inset 2px 2px 0 0 var(--vm-bevel-lo);
    transition: border-color 100ms linear;

    &::placeholder {
        color: rgb(var(--vm-neutral-400));
    }

    &:hover:not(:disabled) {
        border-color: rgb(var(--vm-neutral-bg-400));
    }

    & + .input-help {
        ${tw`mt-1 text-xs`};
        ${(props) => (props.hasError ? tw`text-red-300` : tw`text-neutral-300`)};
    }

    &:not(:disabled):not(:read-only):focus {
        border-color: rgb(var(--vm-accent-400));
        ${(props) => props.hasError && 'border-color: rgb(var(--vm-danger));'};
    }

    &:disabled {
        ${tw`opacity-75`};
    }

    ${(props) => props.isLight && light};
    ${(props) => props.hasError && 'border-color: rgb(var(--vm-danger));'};
`;

const Input = styled.input<Props>`
    &:not([type='checkbox']):not([type='radio']) {
        ${inputStyle};
    }

    &[type='checkbox'],
    &[type='radio'] {
        ${checkboxStyle};

        &[type='radio'] {
            ${tw`rounded-none`};
        }
    }
`;
const Textarea = styled.textarea<Props>`
    ${inputStyle}
`;

export { Textarea };
export default Input;
