export type BeforeInstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: "accepted" | "dismissed" }>;
};

type Listener = () => void;

type InstallWindow = Window & {
    __beaconDeferredInstall?: BeforeInstallPromptEvent | null;
};

let deferred: BeforeInstallPromptEvent | null = null;
let capturing = false;
const listeners = new Set<Listener>();

function notify(): void {
    listeners.forEach((listener) => listener());
}

function capturedEvent(): BeforeInstallPromptEvent | null {
    if (typeof window === "undefined") {
        return deferred;
    }

    return deferred ?? (window as InstallWindow).__beaconDeferredInstall ?? null;
}

function storeEvent(event: BeforeInstallPromptEvent | null): void {
    deferred = event;
    if (typeof window !== "undefined") {
        (window as InstallWindow).__beaconDeferredInstall = event;
    }
    notify();
}

export function capturePwaInstallPrompt(): void {
    if (capturing || typeof window === "undefined") {
        return;
    }

    capturing = true;
    deferred = capturedEvent();

    window.addEventListener("beforeinstallprompt", (event) => {
        event.preventDefault();
        storeEvent(event as BeforeInstallPromptEvent);
    });

    window.addEventListener("beacon:pwa-install-ready", () => {
        deferred = capturedEvent();
        notify();
    });

    window.addEventListener("appinstalled", () => {
        storeEvent(null);
    });

    window.addEventListener("beacon:pwa-installed", () => {
        storeEvent(null);
    });
}

export function getDeferredInstallPrompt(): BeforeInstallPromptEvent | null {
    return capturedEvent();
}

export function subscribePwaInstall(listener: Listener): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

export function waitForInstallPrompt(timeoutMs = 2500): Promise<BeforeInstallPromptEvent | null> {
    const existing = capturedEvent();
    if (existing) {
        return Promise.resolve(existing);
    }

    return new Promise((resolve) => {
        const finish = (event: BeforeInstallPromptEvent | null) => {
            window.clearTimeout(timer);
            unsubscribe();
            resolve(event);
        };

        const unsubscribe = subscribePwaInstall(() => {
            const event = capturedEvent();
            if (event) {
                finish(event);
            }
        });

        const timer = window.setTimeout(() => finish(capturedEvent()), timeoutMs);
    });
}

export async function promptPwaInstall(): Promise<"accepted" | "dismissed" | "unavailable"> {
    const event = capturedEvent() ?? (await waitForInstallPrompt(5000));
    if (!event) {
        return "unavailable";
    }

    storeEvent(null);

    await event.prompt();
    const choice = await event.userChoice;

    return choice.outcome;
}

export function isStandaloneDisplay(): boolean {
    if (typeof window === "undefined") {
        return true;
    }

    return (
        window.matchMedia("(display-mode: standalone)").matches ||
        window.matchMedia("(display-mode: fullscreen)").matches ||
        ("standalone" in navigator &&
            Boolean((navigator as Navigator & { standalone?: boolean }).standalone))
    );
}

export function isMobileViewport(): boolean {
    return window.matchMedia("(max-width: 991.98px)").matches;
}

export function isIosDevice(): boolean {
    const ua = window.navigator.userAgent;

    return /iPad|iPhone|iPod/.test(ua) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
}

export function isIosSafari(): boolean {
    const ua = window.navigator.userAgent;
    const webkit = /WebKit/.test(ua);
    const otherBrowser = /CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);

    return isIosDevice() && webkit && !otherBrowser;
}
