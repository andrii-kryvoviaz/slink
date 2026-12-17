import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type WithoutChild<T> = T extends { child?: any } ? Omit<T, 'child'> : T;
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type WithoutChildren<T> = T extends { children?: any }
  ? Omit<T, 'children'>
  : T;
export type WithoutChildrenOrChild<T> = WithoutChildren<WithoutChild<T>>;
export type WithElementRef<T, U extends HTMLElement = HTMLElement> = T & {
  ref?: U | null;
};

export { toastComponentService } from './toastComponentRegistry.js';
export { ToastComponentService } from './ToastComponentService.js';
export type {
  ToastComponentProps,
  ToastComponentConfig,
} from './ToastComponentService.js';
export { printErrorsAsToastMessage } from './printErrorsAsToastMessage.js';
export { getSkeletonHeight } from './skeletonHeight.js';
export { sounds } from './feedback/index.js';
export { copyText, copyClipboardItems, playCopyFeedback } from './clipboard.js';
export { getNextRovingIndex } from './rovingFocus.js';
export { Key } from './keyboard.js';
export { focus } from './focus.js';
