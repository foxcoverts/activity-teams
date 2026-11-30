import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';

let activeDriver = null;
let activeKey = null;
let suppressRecord = false;

const ensureHandlers = {
    'user-menu-open': ensureUserMenuOpen,
    'help-modal-open': ensureHelpModalOpen,
    'respond-menu-open': ensureRespondMenuOpen,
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

    // Open via Livewire — do not click the Help shortcut. That control is the
    // current step's advanceOn target; a programmatic click would advance twice
    // (once from advanceOn, once from Next's moveNext) and skip the last step.
    window.Livewire?.dispatch('tours-open-help');
}

function ensureRespondMenuOpen() {
    const root = document.querySelector('[data-tour="member.dashboard.respond-choice"]');
    const panel = root?.querySelector('.fi-dropdown-panel');

    if (isVisible(panel)) {
        return;
    }

    // Open via the Filament dropdown shell (mousedown), not a .click() on the
    // Respond button — that button is often the current step's advanceOn target.
    const dropdownTrigger = root?.querySelector('.fi-dropdown-trigger');

    if (dropdownTrigger) {
        dropdownTrigger.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0, cancelable: true }));
    }
}

function runEnsure(name) {
    if (!name || typeof ensureHandlers[name] !== 'function') {
        return;
    }

    ensureHandlers[name]();
}

function ensureDelay(name) {
    if (name === 'help-modal-open') {
        return 400;
    }

    if (name === 'user-menu-open' || name === 'respond-menu-open') {
        return 100;
    }

    return 0;
}

/**
 * Match Driver's own lookup: presence in the document, not computed visibility.
 * A strict visibility check was timing out for 5s on targets that were already there.
 */
function waitForSelector(selector, timeoutMs = 3000) {
    return new Promise((resolve) => {
        if (!selector) {
            resolve(true);

            return;
        }

        if (document.querySelector(selector)) {
            resolve(true);

            return;
        }

        const startedAt = Date.now();

        const timer = window.setInterval(() => {
            if (document.querySelector(selector)) {
                window.clearInterval(timer);
                resolve(true);

                return;
            }

            if (Date.now() - startedAt >= timeoutMs) {
                window.clearInterval(timer);
                resolve(false);
            }
        }, 50);
    });
}

function sleep(ms) {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

function setNextBusy(instance, busy) {
    const nextButton = instance.getState?.()?.popover?.nextButton;

    if (!nextButton) {
        return;
    }

    if (busy) {
        if (!nextButton.dataset.idleLabel) {
            nextButton.dataset.idleLabel = nextButton.textContent ?? '';
        }

        nextButton.disabled = true;
        nextButton.setAttribute('aria-busy', 'true');
        nextButton.textContent = nextButton.dataset.idleLabel
            ? `${nextButton.dataset.idleLabel}…`
            : '…';

        return;
    }

    nextButton.disabled = false;
    nextButton.removeAttribute('aria-busy');

    if (nextButton.dataset.idleLabel) {
        nextButton.textContent = nextButton.dataset.idleLabel;
        delete nextButton.dataset.idleLabel;
    }
}

async function prepareNextStep(instance, nextStep) {
    const nextEnsure = nextStep?.data?.ensure;
    const nextElement = nextStep?.element;
    const needsWait = Boolean(nextEnsure) || Boolean(nextElement && !document.querySelector(nextElement));

    if (!needsWait) {
        return;
    }

    setNextBusy(instance, true);

    try {
        runEnsure(nextEnsure);

        const delay = ensureDelay(nextEnsure);

        if (delay > 0) {
            await sleep(delay);
        }

        await waitForSelector(nextElement);
    } finally {
        setNextBusy(instance, false);
    }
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
                onNextClick: async (_element, _stepConfig, { driver: instance }) => {
                    if (instance.isLastStep()) {
                        instance.moveNext();

                        return;
                    }

                    const currentIndex = instance.getActiveIndex() ?? 0;
                    const nextIndex = currentIndex + 1;
                    const nextStep = instance.getConfig().steps?.[nextIndex];

                    await prepareNextStep(instance, nextStep);

                    // Ensures must not click the current step's advanceOn target, but if
                    // they do (or the visitor clicks it during prepare), Driver may already
                    // have advanced — calling moveNext again would skip a step.
                    if (activeDriver === instance && (instance.getActiveIndex() ?? 0) === currentIndex) {
                        instance.moveNext();
                    }
                },
            },
        };

        return driveStep;
    });

    activeDriver = driver({
        showProgress: true,
        animate: true,
        duration: 200,
        allowClose: true,
        overlayOpacity: 0.5,
        stagePadding: 8,
        // Never use Driver's wait UI — it greys the popover and skips the backdrop.
        waitForElement: 0,
        waitForRemovedElement: 0,
        onElementMissing: () => {
            // Livewire morphs can detach the highlighted node briefly; rebind on the
            // next mutation via Driver's selector lookup instead of greying the tour.
        },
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
