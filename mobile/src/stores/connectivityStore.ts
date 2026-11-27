import { create } from 'zustand';

import { reduceConnectivity, type ConnectivityState } from '@/network/connectivity';

type ConnectivityStore = {
  online: boolean;
  apiReachable: boolean | null;
  state: ConnectivityState;
  setOnline: (online: boolean) => void;
  markApiReachable: (reachable: boolean) => void;
};

export const useConnectivityStore = create<ConnectivityStore>((set, get) => ({
  online: true,
  apiReachable: null,
  state: 'connected',
  setOnline(online) {
    const apiReachable = get().apiReachable;
    set({
      online,
      state: reduceConnectivity(get().state, online, online ? apiReachable : false),
    });
  },
  markApiReachable(reachable) {
    const online = get().online;
    set({
      apiReachable: reachable,
      state: reduceConnectivity(get().state, online, reachable),
    });
  },
}));
