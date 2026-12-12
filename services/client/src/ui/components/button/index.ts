import ButtonContent from './button-content.svelte';
import ButtonIcon from './button-icon.svelte';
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
  ButtonIcon,
  ButtonContent,
  type ButtonProps as Props,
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
