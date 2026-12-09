import styled from 'styled-components/macro';
import tw from 'twin.macro';

const Label = styled.label<{ isLight?: boolean }>`
    ${tw`block text-xs uppercase tracking-wide text-neutral-300 mb-1 sm:mb-2`};
    /* isLight is kept for upstream API compatibility; labels use one colour on every surface. */
`;

export default Label;
