---
name: chrome-pwa-emulator
description:
  Testing the /m web app and its installed (WebAPK) form in Chrome on the Android
  emulator. Use when checking Add to Home screen, Install app, the installed
  window, notification prompts, uninstall behaviour or the service worker on a
  phone-sized Android browser. Not for APKs, Gradle, TWA or Capacitor.
---

# Chrome PWA on the Android emulator

Use this only when a check needs a real Android Chrome or an installed WebAPK. Prefer DevTools device mode or Playwright for layout. Do not use APK or Gradle workflows here.

## Set up

- The SDK is `~/Library/Android/sdk`. `adb` and `emulator` are not on `PATH`: call them by full path.
- Use an AVD with the **Google Play** image (`PlayStore.enabled=true` in its `config.ini`). List AVDs with `emulator -list-avds`.
- Boot headless: `emulator -avd NAME -no-window -no-snapshot-save -no-boot-anim -no-audio`, then `adb wait-for-device` and poll `adb shell getprop sys.boot_completed` until it is `1`. A cold boot takes about 30 seconds.
- `adb reverse tcp:80 tcp:80` (and `tcp:5173` when `npm run dev` is running; its assets load from `localhost:5173`), then open `http://localhost/m` with `adb shell am start -a android.intent.action.VIEW -d http://localhost/m com.android.chrome`. Chrome treats `localhost` as a secure context, so the service worker, manifest and install all work without a tunnel.
- Sign in to the app yourself with a login from the gitignored `.agent-accounts.json` (see `browser-checks`): set the email and password inputs, fire `input` events (the form is Livewire), then `requestSubmit()` the form through DevTools (see Reading page state). Chrome's first run asks to sign in to Chrome: choose **Stay signed out**.
- To tap Chrome's own UI (menu, sheets, dialogs), find the element in `adb exec-out uiautomator dump /dev/tty` by `text`, `content-desc` or `resource-id` (the menu is `com.android.chrome:id/menu_button`) and tap the centre of its `bounds`. Retry the dump while the screen is animating; it returns nothing until the UI is idle.
- Dark mode: `adb shell cmd uimode night yes`, and `night no` for light. `night auto` follows the time of day, so it may stay dark. Screenshots: `adb exec-out screencap -p > /tmp/shot.png`. Tap coordinates are device pixels (1080x2400), not screenshot pixels.
- A headless emulator often shows "System UI isn't responding". It is harmless, but it covers screenshots.

## Reading page state

Remote DevTools gives the page's own view: `chrome://inspect/#devices` on the Mac, then **inspect**. Release-signed Play images give `adb` no access to Chrome's data (`run-as: package not debuggable`).

To check state without the UI, `adb forward tcp:9222 localabstract:chrome_devtools_remote`, list pages at `http://127.0.0.1:9222/json/list` and send `Runtime.evaluate` to a page's `webSocketDebuggerUrl` (Node has `WebSocket`). Target the visible tab: Android freezes background tabs and the call hangs. Useful reads are `navigator.onLine`, `localStorage.getItem('mobile.viewer')`, the `activity-teams-mobile` IndexedDB store counts, and `navigator.serviceWorker.controller`. Auto-review may block actions this way (submitting forms, navigating); ask the product owner to approve.

## Offline

Airplane mode alone is not offline here: `navigator.onLine` turns `false` but `localhost` still answers through `adb reverse`. For a real offline check, also run `adb reverse --remove tcp:80`, then reload a `/m` page; the service worker should serve the offline shell. Restore with `cmd connectivity airplane-mode disable` and `adb reverse tcp:80 tcp:80`.

The Bookings screen saves offline data when it opens, but the server decides what may be saved. A `warm` record with `bookings: 0` is the server's choice, not a failure.

## Installing is not the same as installing

Install is two steps: `⋮` → **Add to Home screen** opens a sheet with **Install** and **Create shortcut**, then Chrome asks again in an **Install app** dialog. Both need **Install**.

Chrome offers Install even when it cannot make a WebAPK. Without a signed-in **Google account in the Play Store**, it quietly adds a shortcut instead. Check which you got:

- Real install: `adb shell pm list packages | grep webapk` shows `org.chromium.webapk.…` a few seconds after the second Install. The package name changes with every install, so look it up each time (`pm list packages | grep webapk | cut -d: -f2`).
- Shortcut: no package, the icon appears instantly, and the log says `WebAPK service unknown_account` (`adb logcat -d | grep -i -E 'Finsky.*webapk|WebAPK service'`). A "not allowed" line also appears on successful installs, so do not rely on it.

Never create a Google account or sign in as someone for the product owner. Ask them to sign in to the Play Store by hand, and to wipe the AVD (Device Manager → Wipe Data) and remove the device from their Google account when finished.

## What to expect

- The notification prompt names the app ("Allow Activities to send you notifications") and the grant belongs to the WebAPK: `adb shell dumpsys package <webapk> | grep POST_NOTIFICATIONS`. `/m` does not ask for notifications itself; trigger one from remote DevTools with `await Notification.requestPermission()`.
- Uninstalling the WebAPK keeps Chrome's session, local storage, IndexedDB and service worker for the site, so it does not sign anyone out. The notification grant goes with the WebAPK: `Notification.permission` in Chrome is back to `default`. On some launchers long-press **Remove** only hides the icon: use App info → Uninstall, or `adb uninstall <package>`, which behaves the same. Chrome offers Install again afterwards.
- **More → Account → Sign out** lands on `/login`, empties `mobile.viewer` and clears every offline store except `audit`. `mobile.appearance` stays.

## Tidy up

`adb reverse --remove-all`, then `adb emu kill`. Do not leave an emulator running that is signed in to a real account.
