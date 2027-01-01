import { useEffect, useState } from "react";
import { useT } from "../../Hooks/useT";
import {
    isIosDevice,
    isIosSafari,
    isStandaloneDisplay,
    promptPwaInstall,
    subscribePwaInstall,
} from "../../lib/pwaInstall";

const SHOW_DELAY_MS = 900;

type PromptMode = "android" | "android-manual" | "ios" | "ios-other";

function currentMode(manualFallback: boolean): PromptMode | null {
    if (isStandaloneDisplay()) {
        return null;
    }

    if (isIosSafari()) {
        return "ios";
    }

    if (isIosDevice()) {
        return "ios-other";
    }

    if (!manualFallback) {
        return "android";
    }

    return "android-manual";
}

export function PwaInstallPrompt() {
    const t = useT();
    const [visible, setVisible] = useState(false);
    const [mode, setMode] = useState<PromptMode | null>(null);
    const [installing, setInstalling] = useState(false);
    const [manualFallback, setManualFallback] = useState(false);

    useEffect(() => {
        if (isStandaloneDisplay()) {
            return;
        }

        let timer: number | undefined;
        let cancelled = false;

        const reveal = (allowManual = manualFallback) => {
            if (cancelled) {
                return;
            }

            const next = currentMode(allowManual);
            if (!next) {
                setVisible(false);
                setMode(null);
                return;
            }

            setMode(next);
            if (timer) {
                window.clearTimeout(timer);
            }
            timer = window.setTimeout(() => {
                if (!cancelled && currentMode(allowManual)) {
                    setVisible(true);
                }
            }, SHOW_DELAY_MS);
        };

        reveal(false);
        const unsubscribe = subscribePwaInstall(() => {
            setManualFallback(false);
            reveal(false);
        });

        return () => {
            cancelled = true;
            if (timer) {
                window.clearTimeout(timer);
            }
            unsubscribe();
        };
    }, []);

    function dismiss() {
        setVisible(false);
    }

    async function install() {
        setInstalling(true);
        try {
            const outcome = await promptPwaInstall();
            if (outcome === "unavailable") {
                setManualFallback(true);
                setMode("android-manual");
                return;
            }
            dismiss();
        } finally {
            setInstalling(false);
        }
    }

    if (!visible || !mode) {
        return null;
    }

    const showInstallButton = mode === "android";

    return (
        <div className="pwa-install" role="dialog" aria-labelledby="pwa-install-title" aria-modal="false">
            <div className="pwa-install__card">
                <button
                    type="button"
                    className="pwa-install__close"
                    onClick={dismiss}
                    aria-label={t("pwa.install.dismiss")}
                >
                    <i className="bi bi-x-lg" aria-hidden="true" />
                </button>

                <div className="pwa-install__icon" aria-hidden="true">
                    <img src="/icons/icon-192-v3.png" alt="" width={48} height={48} />
                </div>

                <div className="pwa-install__body">
                    <p id="pwa-install-title" className="pwa-install__title">
                        {t("pwa.install.title")}
                    </p>
                    <p className="pwa-install__text">
                        {mode === "ios"
                            ? t("pwa.install.ios_body")
                            : mode === "ios-other"
                              ? t("pwa.install.ios_other_body")
                              : mode === "android-manual"
                                ? t("pwa.install.android_manual_body")
                                : t("pwa.install.body")}
                    </p>

                    {mode === "ios" ? (
                        <ol className="pwa-install__steps">
                            <li>
                                {t("pwa.install.ios_step1_before")}
                                <i className="bi bi-box-arrow-up pwa-install__share" aria-hidden="true" />
                                {t("pwa.install.ios_step1_after")}
                            </li>
                            <li>{t("pwa.install.ios_step2")}</li>
                        </ol>
                    ) : null}

                    {mode === "ios-other" ? (
                        <ol className="pwa-install__steps">
                            <li>{t("pwa.install.ios_other_step1")}</li>
                            <li>{t("pwa.install.ios_step2")}</li>
                        </ol>
                    ) : null}

                    {mode === "android-manual" ? (
                        <ol className="pwa-install__steps">
                            <li>{t("pwa.install.android_step1")}</li>
                            <li>{t("pwa.install.android_step2")}</li>
                        </ol>
                    ) : null}

                    <div className="pwa-install__actions">
                        {showInstallButton ? (
                            <button
                                type="button"
                                className="btn btn-primary pwa-install__cta"
                                onClick={() => void install()}
                                disabled={installing}
                            >
                                {installing ? (
                                    <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                                ) : (
                                    <i className="bi bi-download" aria-hidden="true" />
                                )}
                                <span>{t("pwa.install.cta")}</span>
                            </button>
                        ) : (
                            <button type="button" className="btn btn-primary pwa-install__cta" onClick={dismiss}>
                                <i className="bi bi-check2" aria-hidden="true" />
                                <span>{t("pwa.install.got_it")}</span>
                            </button>
                        )}
                        <button type="button" className="btn btn-link pwa-install__later" onClick={dismiss}>
                            {t("pwa.install.later")}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}
