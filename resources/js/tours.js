import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';

let activeDriver = null;
let activeKey = null;
let suppressRecord = false;

window.runAppTour = function runAppTour(key, steps, component) {
    if (!key || !Array.isArray(steps) || steps.length === 0) {
        return;
    }

    if (activeDriver) {
        suppressRecord = true;
        activeDriver.destroy();
        suppressRecord = false;
        activeDriver = null;
    }

    activeKey = key;

    const driverSteps = steps.map((step) => ({
        element: step.element || undefined,
        popover: {
            title: step.title,
            description: step.description,
            side: step.side || 'bottom',
        },
    }));

    activeDriver = driver({
        showProgress: true,
        animate: true,
        allowClose: true,
        overlayOpacity: 0.5,
        stagePadding: 8,
        // Give Livewire time to morph the Help shortcut into the top bar after Start/Replay.
        waitForElement: 3000,
        steps: driverSteps,
        onDestroyed: (_element, _step, { reason } = {}) => {
            const keyToRecord = activeKey;
            activeKey = null;
            activeDriver = null;

            if (suppressRecord || !keyToRecord || !component) {
                return;
            }

            // Public destroy() uses reason "api"; Done uses "done"; close/escape/overlay skip.
            if (reason === 'api' || reason === 'replaced') {
                return;
            }

            component.call(reason === 'done' ? 'tourFinished' : 'tourSkipped', keyToRecord);
        },
    });

    activeDriver.drive();
};
