import { useSyncExternalStore } from 'react'

/**
 * Installing FlipERP as an app (PC or phone). Chrome and Edge fire
 * `beforeinstallprompt` once the page qualifies; we keep the event so an
 * "Install app" button can show the browser's install dialog later.
 */
interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

let deferred: BeforeInstallPromptEvent | null = null
const listeners = new Set<() => void>()
const notify = () => listeners.forEach((listener) => listener())

export function registerPwa() {
  if (!('serviceWorker' in navigator) || !import.meta.env.PROD) return
  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault()
    deferred = event as BeforeInstallPromptEvent
    notify()
  })
  window.addEventListener('appinstalled', () => {
    deferred = null
    notify()
  })
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js').catch(() => {
      // Not installable then, but the site works as before.
    })
  })
}

/** Whether the browser can install the app now, and a function that asks it to. */
export function useInstallPrompt() {
  const canInstall = useSyncExternalStore(
    (listener) => {
      listeners.add(listener)
      return () => listeners.delete(listener)
    },
    () => deferred !== null,
  )

  const install = async () => {
    if (!deferred) return
    const event = deferred
    await event.prompt()
    await event.userChoice
    deferred = null
    notify()
  }

  return { canInstall, install }
}
