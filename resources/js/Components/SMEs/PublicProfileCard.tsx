import { Link, useForm } from "@inertiajs/react";
import { FormEvent, useState } from "react";
import { SectionCard } from "../Common/SectionCard";
import { useT } from "../../Hooks/useT";

export type PublicProfileSettings = {
    enabled: boolean;
    show_sector: boolean;
    show_location: boolean;
    show_registration: boolean;
    url: string;
    print_url: string;
    qr_svg: string | null;
    can_manage: boolean;
};

export function PublicProfileCard({
    enterpriseId,
    settings,
}: {
    enterpriseId: string;
    settings: PublicProfileSettings;
}) {
    const t = useT();
    const form = useForm({
        enabled: settings.enabled,
        show_sector: settings.show_sector,
        show_location: settings.show_location,
        show_registration: settings.show_registration,
    });
    const [copied, setCopied] = useState(false);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.put(`/enterprises/${enterpriseId}/public-profile`, { preserveScroll: true });
    }

    async function copyLink() {
        try {
            await navigator.clipboard.writeText(settings.url);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    }

    return (
        <SectionCard title={t("smes.public.title", undefined, "رمز QR والصفحة العامة")}>
            <p className="enterprise-profile__quiet mb-3">
                {t(
                    "smes.public.help",
                    undefined,
                    "شارك الرمز مع الموردين والزبائن. المسح يفتح بطاقة المنشأة العامة، وليس الملف الداخلي.",
                )}
            </p>

            {settings.enabled && settings.qr_svg ? (
                <div className="enterprise-public-qr mb-3">
                    <div
                        className="enterprise-public-qr__code"
                        dangerouslySetInnerHTML={{ __html: settings.qr_svg }}
                    />
                    <p className="mb-2">
                        <a href={settings.url} target="_blank" rel="noreferrer">
                            {t("smes.public.open", undefined, "فتح الصفحة العامة")}
                        </a>
                    </p>
                    <div className="d-flex flex-wrap gap-2">
                        <button type="button" className="btn btn-outline-secondary" onClick={copyLink}>
                            {copied
                                ? t("smes.public.copied", undefined, "تم نسخ الرابط")
                                : t("smes.public.copy", undefined, "نسخ الرابط")}
                        </button>
                        <a className="btn btn-outline-secondary" href={settings.print_url}>
                            {t("smes.public.print", undefined, "طباعة الرمز")}
                        </a>
                    </div>
                </div>
            ) : (
                <p className="mb-3">
                    {t(
                        "smes.public.disabled",
                        undefined,
                        "الصفحة العامة متوقفة. فعّلها ليظهر رمز QR ويمكن مشاركته.",
                    )}
                </p>
            )}

            {settings.can_manage ? (
                <form onSubmit={submit} className="d-flex flex-column gap-2">
                    <label className="form-check" htmlFor="public-profile-enabled">
                        <input
                            id="public-profile-enabled"
                            className="form-check-input"
                            type="checkbox"
                            checked={form.data.enabled}
                            onChange={(event) => form.setData("enabled", event.target.checked)}
                        />
                        <span className="form-check-label">
                            {t("smes.public.enable", undefined, "إظهار الصفحة العامة ورمز QR")}
                        </span>
                    </label>
                    <label className="form-check" htmlFor="public-profile-sector">
                        <input
                            id="public-profile-sector"
                            className="form-check-input"
                            type="checkbox"
                            checked={form.data.show_sector}
                            onChange={(event) => form.setData("show_sector", event.target.checked)}
                        />
                        <span className="form-check-label">
                            {t("smes.public.show_sector", undefined, "إظهار القطاع")}
                        </span>
                    </label>
                    <label className="form-check" htmlFor="public-profile-location">
                        <input
                            id="public-profile-location"
                            className="form-check-input"
                            type="checkbox"
                            checked={form.data.show_location}
                            onChange={(event) => form.setData("show_location", event.target.checked)}
                        />
                        <span className="form-check-label">
                            {t("smes.public.show_location", undefined, "إظهار الموقع")}
                        </span>
                    </label>
                    <label className="form-check" htmlFor="public-profile-registration">
                        <input
                            id="public-profile-registration"
                            className="form-check-input"
                            type="checkbox"
                            checked={form.data.show_registration}
                            onChange={(event) => form.setData("show_registration", event.target.checked)}
                        />
                        <span className="form-check-label">
                            {t("smes.public.show_registration", undefined, "إظهار حالة التسجيل")}
                        </span>
                    </label>
                    <p className="small text-muted mb-1">
                        {t(
                            "smes.public.private_note",
                            undefined,
                            "الهاتف والبريد والعنوان والبيانات المالية لا تظهر في الصفحة العامة.",
                        )}
                    </p>
                    <button type="submit" className="btn btn-primary" disabled={form.processing}>
                        {t("smes.public.save", undefined, "حفظ إعدادات الصفحة العامة")}
                    </button>
                </form>
            ) : (
                <p className="small text-muted mb-0">
                    {t(
                        "smes.public.manage_hint",
                        undefined,
                        "صاحب المنشأة أو إدارة بيكون يمكنهما تشغيل الصفحة العامة أو إيقافها.",
                    )}
                </p>
            )}

            {settings.enabled ? (
                <p className="mt-3 mb-0">
                    <Link href={settings.url}>{t("smes.public.preview", undefined, "معاينة ما يراه الزائر")}</Link>
                </p>
            ) : null}
        </SectionCard>
    );
}
