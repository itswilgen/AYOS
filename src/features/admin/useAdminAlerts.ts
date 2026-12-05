import { useCallback, useEffect, useRef, useState } from 'react'
import { useAccountRefresh } from '../../lib/realtime/useAccountRefresh'
import { adminService, type AdminAlertCounts } from '../../services/admin.service'

/** Sections that count new records until the admin opens them. The rest count work until it is handled. */
export const NEW_RECORD_SECTIONS = new Set(['users', 'requests', 'reviews', 'audit', 'security'])

/**
 * The numbers beside the admin menu, kept fresh by the live server ("admin" signals) with a timer as the safety
 * net. Opening a section that counts new records starts its count again; staying on it does not, so records
 * that arrive while the admin is there still show once they leave.
 */
export function useAdminAlerts(enabled: boolean, sectionId: string) {
  const [counts, setCounts] = useState<AdminAlertCounts>({})
  const [loaded, setLoaded] = useState(false)
  const refresh = useCallback(async () => {
    const response = await adminService.alerts()
    setCounts(response.data)
    setLoaded(true)
  }, [])
  useEffect(() => {
    if (enabled) void Promise.resolve().then(refresh).catch(() => { /* the next check catches up */ })
  }, [enabled, refresh])
  useAccountRefresh('admin', refresh, enabled)

  const marked = useRef<string | null>(null)
  useEffect(() => {
    if (!loaded || marked.current === sectionId) return
    marked.current = sectionId
    if (NEW_RECORD_SECTIONS.has(sectionId) && (counts[sectionId] ?? 0) > 0) {
      void adminService.markAlertsSeen(sectionId)
        .then(() => setCounts((current) => ({ ...current, [sectionId]: 0 })))
        .catch(() => { /* the number stays until the next try */ })
    }
  }, [loaded, sectionId, counts])

  return counts
}
