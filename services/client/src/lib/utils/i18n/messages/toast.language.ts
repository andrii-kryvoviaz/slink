import { localize } from '../localize';

export const messages = {
  preferences: {
    get updated() {
      return localize('Preferences updated successfully');
    },
  },
  profile: {
    get passwordChanged() {
      return localize('Password changed successfully');
    },
    get updated() {
      return localize('Profile updated successfully');
    },
  },
  tag: {
    created: (name: string) =>
      localize('Tag "{name}" created successfully', { name }),
    moved: (name: string) =>
      localize('Tag "{name}" moved successfully', { name }),
    deleted: (name: string) =>
      localize('Tag "{name}" deleted successfully', { name }),
    get failedToCreate() {
      return localize('Failed to create tag');
    },
    get failedToLoad() {
      return localize('Failed to load tags');
    },
    get failedToLoadChildren() {
      return localize('Failed to load child tags. Please try again.');
    },
  },
  collection: {
    get updated() {
      return localize('Collection updated successfully');
    },
    get failedToCreate() {
      return localize('Failed to create collection');
    },
    get failedToUpdate() {
      return localize('Failed to update collection');
    },
    get failedToDelete() {
      return localize('Failed to delete collection. Please try again later.');
    },
    get failedToLoad() {
      return localize('Failed to load collections');
    },
    get signInToAdd() {
      return localize('Sign in to add images to collections');
    },
    get onlyOwnImages() {
      return localize('You can only add your own images to collections');
    },
    get failedToAddImages() {
      return localize('Some images could not be added to the collection');
    },
  },
  image: {
    get failedToUpdateVisibility() {
      return localize('Failed to update visibility. Please try again later.');
    },
    get failedToGenerateShareLink() {
      return localize('Failed to generate share link. Please try again later.');
    },
    get failedToDelete() {
      return localize('Failed to delete image. Please try again later.');
    },
    get failedToDeleteBatch() {
      return localize('Failed to delete images. Please try again later.');
    },
    deletedFromHistory: (count: string) =>
      localize('Successfully deleted {count} from history', { count }),
    failedToDeleteCount: (count: string) =>
      localize('Failed to delete {count}', { count }),
  },
  bookmark: {
    get added() {
      return localize('Image bookmarked');
    },
    get failedToUpdate() {
      return localize('Failed to update bookmark');
    },
    get signInRequired() {
      return localize('Sign in to bookmark images');
    },
    get cantBookmarkOwn() {
      return localize("You can't bookmark your own images");
    },
  },
  apiKey: {
    get created() {
      return localize('API key created successfully');
    },
    get revoked() {
      return localize('API key revoked successfully');
    },
    get failedToCreate() {
      return localize('Failed to create API key');
    },
    get failedToRevoke() {
      return localize('Failed to revoke API key');
    },
    get failedToGenerateConfig() {
      return localize('Failed to generate ShareX config');
    },
    get failedToDownloadConfig() {
      return localize('Failed to download ShareX config');
    },
  },
  upload: {
    get noFilesSelected() {
      return localize('No files selected');
    },
    get onlyOneFile() {
      return localize('Only one file allowed at a time');
    },
    get timedOut() {
      return localize('Upload failed: server timed out');
    },
    get connectionInterrupted() {
      return localize('Upload failed: connection interrupted');
    },
    get tooLarge() {
      return localize('Upload failed: file is too large');
    },
    get sessionExpired() {
      return localize('Upload failed: upload session expired');
    },
    get cancelled() {
      return localize('Upload cancelled');
    },
  },
  provider: {
    get created() {
      return localize('Provider created');
    },
    get updated() {
      return localize('Provider updated');
    },
    get deleted() {
      return localize('Provider deleted');
    },
  },
  general: {
    get somethingWentWrong() {
      return localize('Something went wrong');
    },
  },
  share: {
    locked: {
      get invalid() {
        return localize('Incorrect password. Try again.');
      },
      get error() {
        return localize('Something went wrong. Please try again.');
      },
    },
  },
};
