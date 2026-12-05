import { File } from 'expo-file-system';

import { getActiveCompanyId } from '@/api/companyContext';
import { apiBaseUrl } from '@/config/env';
import { runAttachmentDownload, cancelStaleAttachmentDownloads } from '@/features/documents/attachmentLifecycle';
import { copyPickedFile } from '@/features/documents/pickerOptions';
import { readToken } from '@/security/memoryStore';
import { secureStore } from '@/security/secureStore';

export type PickedDocument = {
  uri: string;
  name: string;
  mimeType: string;
  /** Read as soon as the file is chosen: Android may clear the app cache before it is sent. */
  bytes?: Uint8Array<ArrayBuffer>;
};

async function withBytes(file: PickedDocument): Promise<PickedDocument> {
  try {
    return { ...file, bytes: await new File(file.uri).bytes() };
  } catch {
    return file; // Read again when it is sent, which reports the failure there.
  }
}

const allowed = new Set(['image/jpeg', 'image/png', 'image/webp', 'application/pdf']);

export async function pickPrivateDocument(): Promise<PickedDocument | null> {
  const picker = await import('expo-document-picker');
  const result = await picker.getDocumentAsync({
    copyToCacheDirectory: copyPickedFile,
    multiple: false,
    type: ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
  });
  if (result.canceled || result.assets.length === 0) {
    return null;
  }
  const asset = result.assets[0];
  if (!asset) {
    return null;
  }
  const mimeType = asset.mimeType && allowed.has(asset.mimeType) ? asset.mimeType : 'application/octet-stream';
  return withBytes({ uri: asset.uri, name: asset.name, mimeType });
}

/** A new photo of a receipt. `denied` when the camera permission is refused. */
export async function captureReceiptPhoto(): Promise<PickedDocument | 'denied' | null> {
  const picker = await import('expo-image-picker');
  if (!(await picker.requestCameraPermissionsAsync()).granted) return 'denied';
  // Compressed to stay within the upload limit; no location or other EXIF is requested.
  const result = await picker.launchCameraAsync({ mediaTypes: 'images', quality: 0.6, exif: false });
  const asset = result.canceled ? undefined : result.assets[0];
  if (!asset) return null;
  const mimeType = asset.mimeType && allowed.has(asset.mimeType) ? asset.mimeType : 'image/jpeg';
  return withBytes({ uri: asset.uri, name: asset.fileName ?? `receipt-${Date.now()}.${mimeType === 'image/png' ? 'png' : 'jpg'}`, mimeType });
}

/**
 * The multipart form for an upload. Expo's `fetch` reads a file part through `bytes()` and rejects
 * React Native's older `{ uri }` file object. The name and type become the part's file name and
 * content type. The file is read only when the request is sent.
 */
export function documentForm(file: PickedDocument, fields: Record<string, string>): FormData {
  const form = new FormData();
  const part = {
    name: file.name,
    type: file.mimeType,
    bytes: async () => file.bytes ?? new File(file.uri).bytes(),
  };
  form.append('file', part as unknown as Blob);
  for (const [key, value] of Object.entries(fields)) {
    if (value.trim() !== '') {
      form.append(key, value.trim());
    }
  }
  return form;
}

/** Downloads through the authorized attachment route into an identity-scoped temp file. The bytes are not written to SQLite. */
export async function sharePrivateAttachment(attachmentId: number): Promise<void> {
  await sharePrivateFile(attachmentId, `/attachments/${attachmentId}/download`);
}

/** Downloads an authorised file for the current identity and hands it to the share sheet. */
export async function sharePrivateFile(id: number, path: string, extension?: string): Promise<void> {
  const token = await readToken(secureStore);
  if (!token) {
    throw new Error('missing token');
  }
  const fileSystem = await import('expo-file-system/legacy');
  const sharing = await import('expo-sharing');
  const headers: Record<string, string> = {
    Accept: '*/*',
    Authorization: `Bearer ${token}`,
  };
  const companyId = getActiveCompanyId();
  if (companyId) {
    headers['X-Company-Id'] = companyId;
  }
  const directory = fileSystem.cacheDirectory;
  if (!directory) {
    throw new Error('cache unavailable');
  }
  await runAttachmentDownload({
    attachmentId: id,
    extension,
    url: `${apiBaseUrl}${path}`,
    headers,
    cacheDirectory: directory,
    nonce: `${Date.now()}-${Math.random().toString(16).slice(2)}`,
    download: async (url, destination, requestHeaders, registerCancel) => {
      const resumable = fileSystem.createDownloadResumable(url, destination, { headers: requestHeaders });
      registerCancel(() => {
        void resumable.pauseAsync().catch(() => undefined);
      });
      const result = await resumable.downloadAsync();
      if (!result) {
        return { status: 0, uri: destination };
      }
      return { status: result.status, uri: result.uri };
    },
    remove: async (uri) => {
      await fileSystem.deleteAsync(uri, { idempotent: true });
    },
    share: async (uri) => {
      if (await sharing.isAvailableAsync()) {
        await sharing.shareAsync(uri);
      }
    },
  });
}

/**
 * Stops downloads from the previous identity and removes private cache files.
 * Pending offline evidence in SQLite is not touched.
 */
export async function clearPrivateAttachmentCache(): Promise<void> {
  const abandoned = cancelStaleAttachmentDownloads();
  try {
    const fileSystem = await import('expo-file-system/legacy');
    const directory = fileSystem.cacheDirectory;
    if (!directory) {
      return;
    }
    const names = await fileSystem.readDirectoryAsync(directory);
    const uris = [
      ...names.filter((name) => name.startsWith('attachment-')).map((name) => `${directory}${name}`),
      ...abandoned.map((item) => item.tempUri),
    ];
    await Promise.all(uris.map((uri) => fileSystem.deleteAsync(uri, { idempotent: true })));
  } catch {
    // Cache cleanup must not block logout or company switch.
  }
}
