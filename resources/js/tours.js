import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';

let activeDriver = null;
let activeKey = null;
let suppressRecord = false;

const ensureHandlers = {
    'user-menu-open': ensureUserMenuOpen,
    'help-modal-open': ensureHelpModalOpen,
};

function isVisible(element) {
    if (!element || !element.isConnected) {
        return false;
    }

    const style = window.getComputedStyle(element);

    return style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0';
}

function ensureUserMenuOpen() {
    const panel = document.querySelector('.fi-user-menu .fi-dropdown-panel');

    if (isVisible(panel)) {
        return;
    }

    const trigger = document.querySelector('.fi-user-menu .fi-dropdown-trigger');

    if (!trigger) {
        return;
    }

    trigger.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0, cancelable: true }));
}

function ensureHelpModalOpen() {
    if (document.querySelector('[data-tour="member.help.auto-start"]')) {
        return;
    }

    const shortcut = document.querySelector('[data-tour="member.dashboard.help"] button, [data-tour="member.dashboard.help"]');

    if (shortcut) {
        shortcut.click();

        return;
    }

    window.Livewire?.dispatch('tours-open-help');
}

function runEnsure(name) {
    if (!name || typeof ensureHandlers[name] !== 'function') {
        return;
    }

    ensureHandlers[name]();
}

function ensureDelay(name) {
    if (name === 'help-modal-open') {
        return 200;
    }

    if (name === 'user-menu-open') {
        return 100;
    }

    return 0;
}

window.runAppTour = function runAppTour(config, component) {
    const key = config?.key;
    const steps = config?.steps;
    const overlayClickBehavior = config?.overlayClickBehavior || 'none';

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

    const driverSteps = steps.map((step) => {
        const driveStep = {
            element: step.element || undefined,
            allowPageInteraction: Boolean(step.allowPageInteraction),
            advanceOn: step.advanceOn || undefined,
            data: {
                ensure: step.ensure || null,
            },
            popover: {
                title: step.title,
                description: step.description,
                side: step.side || 'bottom',
                onNextClick: (_element, _stepConfig, { driver: instance }) => {
                    if (instance.isLastStep()) {
                        instance.moveNext();

                        return;
                    }

                    const nextIndex = (instance.getActiveIndex() ?? 0) + 1;
                    const nextEnsure = instance.getConfig().steps?.[nextIndex]?.data?.ensure;

                    runEnsure(nextEnsure);

                    window.setTimeout(() => {
                        if (activeDriver === instance) {
                            instance.moveNext();
                        }
                    }, ensureDelay(nextEnsure));
                },
            },
        };

        return driveStep;
    });

    activeDriver = driver({
        showProgress: true,
        animate: true,
        allowClose: true,
        overlayOpacity: 0.5,
        stagePadding: 8,
        waitForElement: 3000,
        overlayClickBehavior,
        steps: driverSteps,
        onHighlightStarted: (_element, step) => {
            runEnsure(step?.data?.ensure);
        },
        onDestroyed: (_element, _step, { reason } = {}) => {
            const keyToRecord = activeKey;
            activeKey = null;
            activeDriver = null;

            if (suppressRecord || !keyToRecord || !component) {
                return;
            }

            if (reason === 'api' || reason === 'replaced') {
                return;
            }

            component.call(reason === 'done' ? 'tourFinished' : 'tourSkipped', keyToRecord);
        },
    });

    const firstEnsure = driverSteps[0]?.data?.ensure;
    runEnsure(firstEnsure);

    window.setTimeout(() => {
        if (activeDriver) {
            activeDriver.drive();
        }
    }, ensureDelay(firstEnsure));
};
