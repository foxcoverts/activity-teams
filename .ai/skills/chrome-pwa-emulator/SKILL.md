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
- `adb reverse tcp:80 tcp:80` (and `tcp:5173` for `npm run dev`), then open `http://localhost/m` with `adb shell am start -a android.intent.action.VIEW -d http://localhost/m com.android.chrome`. Chrome treats `localhost` as a secure context, so the service worker, manifest and install all work without a tunnel.
- Sign in to the app with a login from the gitignored `.agent-accounts.json` (see `browser-checks`). Chrome's first run asks to sign in: choose **Stay signed out**.
- Dark mode: `adb shell cmd uimode night yes`, and `night auto` when done. Screenshots: `adb exec-out screencap -p > /tmp/shot.png`. Tap coordinates are device pixels (1080x2400), not screenshot pixels.

## Installing is not the same as installing

Chrome offers **Install app** even when it cannot make a WebAPK. Without a signed-in **Google account in the Play Store**, it quietly adds a shortcut instead. Check which you got:

- Real install: `adb shell pm list packages | grep webapk` shows `org.chromium.webapk.…`, and it took a few seconds.
- Shortcut: no package, the icon appears instantly, and the log says `Finsky … not allowed … unknown_account` (`adb logcat -d | grep -i -E 'Finsky.*webapk|WebAPK service'`).

Never create a Google account or sign in as someone for the product owner. Ask them to sign in to the Play Store by hand, and to wipe the AVD (Device Manager → Wipe Data) and remove the device from their Google account when finished.

## What to expect

- The notification prompt names the app ("Allow Activities to send you notifications") and the grant belongs to the WebAPK: `adb shell dumpsys package <webapk> | grep POST_NOTIFICATIONS`. `/m` does not ask for notifications itself; trigger one from remote DevTools with `await Notification.requestPermission()`.
- Uninstalling the WebAPK keeps Chrome's session, local storage, IndexedDB and service worker for the site. It does not sign anyone out. Use **More → Account → Sign out**. On some launchers long-press **Remove** only hides the icon: use App info → Uninstall, or `adb uninstall <webapk>`.
- Inspect the installed window with remote DevTools: `chrome://inspect/#devices` on the Mac, then **inspect**. Release-signed Play images give `adb` no access to Chrome's data.

## Tidy up

`adb reverse --remove-all`, then `adb emu kill`. Do not leave an emulator running that is signed in to a real account.
