import Input from './dropzone-input.svelte';
import Overlay from './dropzone-overlay.svelte';

export {
  Input,
  Overlay,
  //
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
