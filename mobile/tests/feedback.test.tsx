import { fireEvent, render, screen } from '@testing-library/react-native';

import { ConfirmationDialog, NoticeDialog, ProcessingDialog } from '@/components/ConfirmationDialog';
import '@/i18n';
import { ThemeProvider } from '@/theme/ThemeProvider';
import { hideToast, showError, showQueued, showSuccess, useToastStore } from '@/components/Toast';

describe('shared feedback', () => {
  beforeEach(() => { hideToast(); });

  it('keeps one notice for a repeated message and tells the kinds apart', () => {
    showSuccess('Saved');
    const first = useToastStore.getState().id;
    showSuccess('Saved');
    expect(useToastStore.getState().id).toBe(first);
    showError('Refused');
    expect(useToastStore.getState()).toMatchObject({ kind: 'error', message: 'Refused' });
    showQueued('Saved on this device');
    expect(useToastStore.getState().kind).toBe('queued');
  });

  it('never confirms when a destructive dialog is dismissed', async () => {
    const onConfirm = jest.fn();
    const onCancel = jest.fn();
    await render(<ThemeProvider preference="light"><ConfirmationDialog visible title="Delete trip?" tone="danger" confirmLabel="Delete" onConfirm={onConfirm} onCancel={onCancel} /></ThemeProvider>);
    await fireEvent.press(screen.getByText('Cancel', { includeHiddenElements: true }));
    expect(onCancel).toHaveBeenCalled();
    expect(onConfirm).not.toHaveBeenCalled();
  });

  it('shows a notice with one button and a processing dialog without any', async () => {
    const onClose = jest.fn();
    await render(<ThemeProvider preference="light"><NoticeDialog visible tone="error" body="The server refused this entry." onClose={onClose} /></ThemeProvider>);
    expect(screen.getByText('The server refused this entry.', { includeHiddenElements: true })).toBeTruthy();
    await fireEvent.press(screen.getByText('OK', { includeHiddenElements: true }));
    expect(onClose).toHaveBeenCalled();
    await render(<ThemeProvider preference="light"><ProcessingDialog visible label="Posting" /></ThemeProvider>);
    expect(screen.getByText('Posting', { includeHiddenElements: true })).toBeTruthy();
  });
});
