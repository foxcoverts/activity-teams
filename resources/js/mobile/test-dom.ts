export function html(node: Element | null | undefined): HTMLElement {
    if (!(node instanceof HTMLElement)) {
        throw new Error('Expected an HTML element');
    }

    return node;
}

export function dialog(node: Element | null | undefined): HTMLDialogElement {
    if (!(node instanceof HTMLDialogElement)) {
        throw new Error('Expected a dialog');
    }

    return node;
}

export function select(node: Element | null | undefined): HTMLSelectElement {
    if (!(node instanceof HTMLSelectElement)) {
        throw new Error('Expected a select');
    }

    return node;
}

export function input(node: Element | null | undefined): HTMLInputElement {
    if (!(node instanceof HTMLInputElement)) {
        throw new Error('Expected an input');
    }

    return node;
}

export function textarea(node: Element | null | undefined): HTMLTextAreaElement {
    if (!(node instanceof HTMLTextAreaElement)) {
        throw new Error('Expected a textarea');
    }

    return node;
}

export function anchor(node: Element | null | undefined): HTMLAnchorElement {
    if (!(node instanceof HTMLAnchorElement)) {
        throw new Error('Expected a link');
    }

    return node;
}

export function button(node: Element | null | undefined): HTMLButtonElement {
    if (!(node instanceof HTMLButtonElement)) {
        throw new Error('Expected a button');
    }

    return node;
}

export function form(node: Element | null | undefined): HTMLFormElement {
    if (!(node instanceof HTMLFormElement)) {
        throw new Error('Expected a form');
    }

    return node;
}

export function details(node: Element | null | undefined): HTMLDetailsElement {
    if (!(node instanceof HTMLDetailsElement)) {
        throw new Error('Expected a details element');
    }

    return node;
}

export function query(root: ParentNode, selector: string): Element | null {
    return root.querySelector(selector);
}

export function ensureDialogPolyfill() {
    if (!('showModal' in HTMLDialogElement.prototype)) {
        Object.defineProperty(HTMLDialogElement.prototype, 'showModal', {
            configurable: true,
            value(this: HTMLDialogElement) {
                this.open = true;
            },
        });
    }

    if (!('close' in HTMLDialogElement.prototype)) {
        Object.defineProperty(HTMLDialogElement.prototype, 'close', {
            configurable: true,
            value(this: HTMLDialogElement) {
                this.open = false;
                this.dispatchEvent(new Event('close'));
            },
        });
    }
}

export function tap(element: EventTarget) {
    const event = new MouseEvent('click', { bubbles: true, cancelable: true });
    element.dispatchEvent(event);

    return event;
}
