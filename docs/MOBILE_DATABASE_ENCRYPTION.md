# Mobile database encryption

`expo-sqlite` ~58.0.18 in Expo Go does not link SQLCipher. `openAppDatabase` runs `PRAGMA cipher_version`. An empty result or an error means encryption is not verified.

When that happens:

- New pending operations, cache rows, and attachment queue rows are not inserted.
- The existing plaintext file is not replaced and its quarantined rows are not deleted.
- Keys are not hardcoded and are not logged. A future development build must create a random key and keep it in SecureStore or the platform keystore.
- Backup of an encrypted database without the key is not recoverable. Device loss loses the local queue. The server remains the source of truth. Pending rows that never synced cannot be reconstructed.

Do not treat a Jest double of `encryptionVerified(true)` as a device proof.
