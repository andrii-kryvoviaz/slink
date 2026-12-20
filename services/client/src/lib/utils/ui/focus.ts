import type { Attachment } from 'svelte/attachments';

type Options = {
  readonly when?: () => unknown;
  readonly select?: boolean;
};

export const focus =
  ({ when = () => true, select = false }: Options = {}): Attachment<
    HTMLInputElement | HTMLTextAreaElement
  > =>
  (element) => {
    if (!when()) return;
    element.focus();
    if (select) element.select();
  };
