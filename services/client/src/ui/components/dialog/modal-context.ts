import { context } from '@slink/lib/state';

import type {
  ModalAnimation,
  ModalBackdrop,
  ModalVariant,
} from './modal.theme.js';

export type ModalContext = {
  variant: ModalVariant;
  backdrop: ModalBackdrop;
  animation: ModalAnimation;
};

export const Modal = context<ModalContext>({
  variant: 'blue',
  backdrop: 'enabled',
  animation: 'fade',
});
