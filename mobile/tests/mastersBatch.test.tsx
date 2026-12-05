/// <reference types="jest" />
import { renderHook } from '@testing-library/react-native';

import { editPayload, fieldFormatError } from '@/features/masters/contract';
import { useUploadOnce } from '@/features/documents/useUploadOnce';

const mockRequest = jest.fn();
jest.mock('@/api/runtime', () => ({ api: { request: (...args: unknown[]) => mockRequest(...args) } }));
jest.mock('@/features/documents/privateFile', () => ({ documentForm: () => ({}) }));

it('sends null only for a stored value the user emptied and the server can store empty', () => {
  const fields = [{ key: 'name', required: true }, { key: 'notes' }, { key: 'insurance_expires_on' }, { key: 'opening_balance', keep: true }, { key: 'model' }];
  expect(editPayload(
    { name: 'A', notes: '', insurance_expires_on: ' ', opening_balance: '', model: '' },
    { name: 'A', notes: 'old', insurance_expires_on: '2026-01-01', opening_balance: '5.00', model: '' },
    fields,
  )).toEqual({ name: 'A', notes: null, insurance_expires_on: null });
});

it('rejects values the server would not accept', () => {
  expect(fieldFormatError('emergency_contact_mobile', 'abc')).toBe('validation.mobile');
  expect(fieldFormatError('email', 'a@b')).toBe('validation.email');
  expect(fieldFormatError('opening_balance', '-10.50')).toBeNull();
  expect(fieldFormatError('salary_amount', '-1')).toBe('validation.number');
  expect(fieldFormatError('notes', 'anything')).toBeNull();
});

it('retries a lost upload with the same key and does not send a stored file again', async () => {
  const file = { uri: 'file:///a.pdf', name: 'a.pdf', mimeType: 'application/pdf' };
  mockRequest.mockRejectedValueOnce(new Error('lost')).mockResolvedValue({ data: { attachment: { id: 9 } } });
  const { result } = await renderHook(() => useUploadOnce());
  const [upload] = result.current;
  await expect(upload('/attachments', file, {})).rejects.toThrow('lost');
  await upload('/attachments', file, {});
  await upload('/attachments', file, {});
  expect(mockRequest).toHaveBeenCalledTimes(2);
  expect(mockRequest.mock.calls[1][0].idempotencyKey).toBe(mockRequest.mock.calls[0][0].idempotencyKey);
  await upload('/attachments', { ...file, uri: 'file:///b.pdf' }, {});
  expect(mockRequest.mock.calls[2][0].idempotencyKey).not.toBe(mockRequest.mock.calls[0][0].idempotencyKey);
});
