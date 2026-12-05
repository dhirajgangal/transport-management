import {
  IDENTITY_CHANGED,
  currentIdentity,
  isCurrentGeneration,
  subscribeIdentity,
  type Identity,
} from '@/session/identityBoundary';

/** A private download bound to the identity that started it. */
export type AttachmentDownload = {
  generation: number;
  userId: number;
  companyId: number | null;
  attachmentId: number;
  tempUri: string;
  cancel: () => void;
};

const active = new Set<AttachmentDownload>();

export function activeAttachmentDownloads(): readonly AttachmentDownload[] {
  return [...active];
}

export function trackAttachmentDownload(download: AttachmentDownload): void {
  active.add(download);
}

export function untrackAttachmentDownload(download: AttachmentDownload): void {
  active.delete(download);
}

/** Cancels downloads that no longer match the active identity. Returns the abandoned temp files. */
export function cancelStaleAttachmentDownloads(identity: Identity = currentIdentity()): AttachmentDownload[] {
  const stale = [...active].filter(
    (item) => item.generation !== identity.generation || item.userId !== identity.userId || item.companyId !== identity.companyId,
  );
  for (const item of stale) {
    active.delete(item);
    try {
      item.cancel();
    } catch {
      // Cancellation is best-effort. The publish check still rejects the bytes.
    }
  }
  return stale;
}

subscribeIdentity(() => {
  cancelStaleAttachmentDownloads(currentIdentity());
});

export function attachmentTempName(
  scope: Pick<Identity, 'generation' | 'userId' | 'companyId'>,
  attachmentId: number,
  nonce: string,
): string {
  const company = scope.companyId === null ? 'none' : String(scope.companyId);
  const user = scope.userId === null ? 'none' : String(scope.userId);
  return `attachment-tmp-${scope.generation}-${user}-${company}-${attachmentId}-${nonce}`;
}

/** A file may be opened or shared only for the identity that started the download, and only after HTTP 200. */
export function isPublishableAttachment(started: AttachmentDownload, identity: Identity, status: number): boolean {
  return status === 200
    && identity.userId !== null
    && started.userId === identity.userId
    && started.companyId === identity.companyId
    && started.generation === identity.generation
    && isCurrentGeneration(started.generation);
}

export function staleAttachmentError(): Error & { code: string } {
  const error = new Error('The signed-in user or company changed before the file could be opened.') as Error & { code: string };
  error.code = IDENTITY_CHANGED;
  return error;
}

/**
 * Production download sequence. The file is shared only after a second identity check.
 * A late download deletes its temp file and does not open it.
 */
export async function runAttachmentDownload(input: {
  attachmentId: number;
  url: string;
  headers: Record<string, string>;
  cacheDirectory: string;
  nonce: string;
  /** Keeps the file type visible to the app that receives the shared file. */
  extension?: string;
  download: (
    url: string,
    destination: string,
    headers: Record<string, string>,
    registerCancel: (cancel: () => void) => void,
  ) => Promise<{ status: number; uri: string }>;
  remove: (uri: string) => Promise<void>;
  share: (uri: string) => Promise<void>;
}): Promise<void> {
  const startedIdentity = currentIdentity();
  if (startedIdentity.userId === null) {
    throw staleAttachmentError();
  }
  const tempUri = `${input.cacheDirectory}${attachmentTempName(startedIdentity, input.attachmentId, input.nonce)}${input.extension ? `.${input.extension}` : ''}`;
  const record: AttachmentDownload = {
    generation: startedIdentity.generation,
    userId: startedIdentity.userId,
    companyId: startedIdentity.companyId,
    attachmentId: input.attachmentId,
    tempUri,
    cancel: () => undefined,
  };
  trackAttachmentDownload(record);
  try {
    const result = await input.download(input.url, tempUri, input.headers, (cancel) => {
      record.cancel = cancel;
    });
    const now = currentIdentity();
    if (!isPublishableAttachment(record, now, result.status)) {
      if (result.status !== 200 && record.generation === now.generation && record.userId === now.userId && record.companyId === now.companyId) {
        throw new Error('download failed');
      }
      throw staleAttachmentError();
    }
    await input.share(result.uri);
  } catch (error) {
    await input.remove(tempUri);
    throw error;
  } finally {
    untrackAttachmentDownload(record);
  }
}
