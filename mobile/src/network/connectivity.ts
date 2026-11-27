export type ConnectivityState = 'connected' | 'offline' | 'restored' | 'api_unavailable';

export function reduceConnectivity(
  previous: ConnectivityState,
  online: boolean,
  apiReachable: boolean | null,
): ConnectivityState {
  if (!online) {
    return 'offline';
  }
  if (apiReachable === false) {
    return 'api_unavailable';
  }
  if (previous === 'offline' || previous === 'api_unavailable') {
    return 'restored';
  }
  return 'connected';
}
