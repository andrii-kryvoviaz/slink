import ButtonContent from './button-content.svelte';
import ButtonIcon from './button-icon.svelte';
import Plain from './button-plain.svelte';
import type { PlainProps } from './button-plain.svelte';
import Root, { buttonInnerVariants, buttonVariants } from './button.svelte';
import type {
  ButtonFontWeight,
  ButtonMotion,
  ButtonPadding,
  ButtonProps,
  ButtonRounded,
  ButtonSize,
  ButtonSpacing,
  ButtonStatus,
  ButtonVariant,
} from './button.svelte';

export {
  Root,
  Plain,
  ButtonIcon,
  ButtonContent,
  type ButtonProps as Props,
  type PlainProps,
  //
  Root as Button,
  buttonVariants,
  buttonInnerVariants,
  type ButtonProps,
  type ButtonSize,
  type ButtonSpacing,
  type ButtonVariant,
  type ButtonRounded,
  type ButtonFontWeight,
  type ButtonMotion,
  type ButtonPadding,
  type ButtonStatus,
};

export type ButtonAttributes = Extract<ButtonProps, { href?: never }>;
