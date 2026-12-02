import { useEffect, useRef } from 'react'
import { usePolling } from '../hooks/usePolling'
import { onAccountSignal, useLiveConnected, type AccountSignal } from './live-chat'

/**
 * Runs `task` when the live server says this kind of thing changed on the signed-in account. The timer is the
 * safety net: rare while the live connection is up, every minute while it is down.
 */
export function useAccountRefresh(kind: AccountSignal['kind'], task: () => Promise<unknown>, enabled = true) {
  const live = useLiveConnected()
  const latest = useRef(task)
  useEffect(() => { latest.current = task })

  useEffect(() => {
    if (!enabled) return
    return onAccountSignal((signal) => {
      if (signal.kind === kind) void latest.current().catch(() => { /* the next check catches up */ })
    })
  }, [enabled, kind])

  usePolling(task, { interval: live ? 180_000 : 60_000, hiddenInterval: 180_000, enabled })
}
