import { getActiveCompanyId } from '@/api/companyContext';
import { apiBaseUrl } from '@/config/env';
import { readToken } from '@/security/memoryStore';
import { secureStore } from '@/security/secureStore';

export type PickedDocument = {
  uri: string;
  name: string;
  mimeType: string;
};

const allowed = new Set(['image/jpeg', 'image/png', 'image/webp', 'application/pdf']);

export async function pickPrivateDocument(): Promise<PickedDocument | null> {
  const picker = await import('expo-document-picker');
  const result = await picker.getDocumentAsync({
    copyToCacheDirectory: true,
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
  return { uri: asset.uri, name: asset.name, mimeType };
}

export function documentForm(file: PickedDocument, fields: Record<string, string>): FormData {
  const form = new FormData();
  form.append('file', { uri: file.uri, name: file.name, type: file.mimeType } as unknown as Blob);
  for (const [key, value] of Object.entries(fields)) {
    if (value.trim() !== '') {
      form.append(key, value.trim());
    }
  }
  return form;
}

/** Downloads through the authorized attachment route into the app cache. The bytes are not written to SQLite. */
export async function sharePrivateAttachment(attachmentId: number): Promise<void> {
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
  const destination = `${fileSystem.cacheDirectory}attachment-${attachmentId}`;
  const result = await fileSystem.downloadAsync(`${apiBaseUrl}/attachments/${attachmentId}/download`, destination, { headers });
  if (result.status !== 200) {
    throw new Error('download failed');
  }
  if (await sharing.isAvailableAsync()) {
    await sharing.shareAsync(result.uri);
  }
}

/** Removes downloaded attachment files so the next signed-in user cannot open them from this cache. */
export async function clearPrivateAttachmentCache(): Promise<void> {
  try {
    const fileSystem = await import('expo-file-system/legacy');
    const directory = fileSystem.cacheDirectory;
    if (!directory) {
      return;
    }
    const names = await fileSystem.readDirectoryAsync(directory);
    await Promise.all(
      names
        .filter((name) => name.startsWith('attachment-'))
        .map((name) => fileSystem.deleteAsync(`${directory}${name}`, { idempotent: true })),
    );
  } catch {
    // Cache cleanup must not block logout or company switch.
  }
}
