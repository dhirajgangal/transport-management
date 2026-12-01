/// <reference types="jest" />
/**
 * Uploads are checked against Expo's own multipart converter, the code that runs behind `fetch` on a
 * device. Only the file read is replaced. This is not a device test.
 */
import { convertFormDataAsync } from 'expo/src/winter/fetch/convertFormData';

import { documentForm } from '@/features/documents/privateFile';

const mockRead = jest.fn();

jest.mock('expo-file-system', () => ({
  File: class {
    mockUri: string;
    constructor(mockUri: string) {
      this.mockUri = mockUri;
    }
    bytes() {
      return mockRead(this.mockUri);
    }
  },
}));
jest.mock('@/config/env', () => ({ apiBaseUrl: 'http://api.test' }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: jest.fn(), set: jest.fn(), remove: jest.fn() } }));

// The form class the device uses: React Native's, with Expo's additions.
const { default: ReactNativeFormData } = jest.requireActual<{ default: typeof FormData }>('react-native/Libraries/Network/FormData');
const { installFormDataPatch } = jest.requireActual<{ installFormDataPatch: (form: typeof FormData) => unknown }>('expo/src/winter/FormData');
const DeviceFormData = installFormDataPatch(ReactNativeFormData) as typeof FormData;
const testFormData = globalThis.FormData;

beforeAll(() => {
  expect(typeof DeviceFormData).toBe('function');
  globalThis.FormData = DeviceFormData;
});
afterAll(() => { globalThis.FormData = testFormData; });
beforeEach(() => { mockRead.mockReset().mockResolvedValue(new TextEncoder().encode('RECEIPT-BYTES')); });

const picked = { uri: 'file:///cache/DocumentPicker/abc.jpg', name: 'diesel bill.jpg', mimeType: 'image/jpeg' };

describe('document picker', () => {
  it('asks Android for the original file, and other platforms for a readable copy', () => {
    for (const [os, copy] of [['android', false], ['ios', true]] as const) {
      jest.isolateModules(() => {
        const { Platform } = jest.requireActual<typeof import('react-native')>('react-native');
        Object.defineProperty(Platform, 'OS', { configurable: true, get: () => os });
        expect(jest.requireActual<typeof import('@/features/documents/pickerOptions')>('@/features/documents/pickerOptions').copyPickedFile).toBe(copy);
      });
    }
  });
});

describe('document upload form', () => {
  it('is sent as a named, typed file part with the file bytes and the same fields', async () => {
    const form = documentForm(picked, { purpose: 'diesel_receipt', attachable_type: 'diesel_entry', expires_on: '  ' });
    expect(mockRead).not.toHaveBeenCalled();
    const { body } = await convertFormDataAsync(form, 'BOUNDARY');
    const text = new TextDecoder().decode(body);
    expect(mockRead).toHaveBeenCalledWith(picked.uri);
    expect(text).toContain('content-disposition: form-data; name="file"; filename="diesel%20bill.jpg"\r\ncontent-type: image/jpeg\r\n\r\nRECEIPT-BYTES\r\n');
    expect(text).toContain('name="purpose"\r\n\r\ndiesel_receipt\r\n');
    expect(text).toContain('name="attachable_type"\r\n\r\ndiesel_entry\r\n');
    // A blank field is left out, as before.
    expect(text).not.toContain('expires_on');
  });

  it('would be refused in the older uri shape, which is what failed on the device', async () => {
    const form = new FormData();
    form.append('file', { uri: picked.uri, name: picked.name, type: picked.mimeType } as unknown as Blob);
    await expect(convertFormDataAsync(form, 'BOUNDARY')).rejects.toThrow('Unsupported FormDataPart implementation');
  });

  it('fails the send when the file can no longer be read', async () => {
    mockRead.mockRejectedValue(new Error('missing file'));
    await expect(convertFormDataAsync(documentForm(picked, {}), 'BOUNDARY')).rejects.toThrow('missing file');
  });
});
