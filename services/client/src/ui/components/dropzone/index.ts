import Input from './dropzone-input.svelte';
import Overlay from './dropzone-overlay.svelte';
import Root from './dropzone.svelte';

export {
  Root,
  Input,
  Overlay,
  //
  Root as DropzoneRoot,
  Input as DropzoneInput,
  Overlay as DropzoneOverlay,
};

export { Dropzone } from './context.svelte.js';

export type {
  DragHandlers,
  FileDropOptions,
  FileDropRejectReason,
} from './context.svelte.js';

export { dropzoneInputTheme, dropzoneOverlayTheme } from './dropzone.theme';
