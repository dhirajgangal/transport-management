import { useRef } from 'react';

import { api } from '@/api/runtime';
import { documentForm, type PickedDocument } from '@/features/documents/privateFile';

/**
 * Sends a chosen file once. A retry of the same file and fields reuses the same Idempotency-Key, so a
 * lost reply cannot store a second copy, and a stored reply is reused without sending again, so a
 * failed entry does not upload the receipt twice. `forget` starts over after the entry is saved.
 */
export function useUploadOnce() {
  const last = useRef<{ signature: string; key: string; data?: Record<string, unknown> } | null>(null);
  const upload = async (path: string, file: PickedDocument, fields: Record<string, string>): Promise<Record<string, unknown>> => {
    const signature = JSON.stringify([path, file.uri, file.name, fields]);
    if (last.current?.signature !== signature) {
      last.current = { signature, key: `upload-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}` };
    }
    const attempt = last.current;
    if (!attempt.data) {
      const response = await api.request<Record<string, unknown>>({ method: 'POST', path, formData: documentForm(file, fields), idempotencyKey: attempt.key });
      attempt.data = response.data;
    }
    return attempt.data;
  };
  const forget = () => {
    last.current = null;
  };
  return [upload, forget] as const;
}
