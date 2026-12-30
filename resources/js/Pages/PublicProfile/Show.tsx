import { Head, Link } from "@inertiajs/react";
import { LandingLayout } from "../../Layouts/LandingLayout";
import { useT } from "../../Hooks/useT";
import "../../../css/public-profile.css";

type Profile = {
    business_name: string;
    sector: string | null;
    location_label: string | null;
    registration_status_label: string | null;
};

export default function Show({ profile }: { profile: Profile }) {
    const t = useT();

    return (
        <LandingLayout title={profile.business_name}>
            <Head>
                <meta name="robots" content="noindex,nofollow" />
            </Head>
            <section className="public-profile" aria-labelledby="public-profile-title">
                <p className="public-profile__kicker">
                    {t("public_profile.kicker", undefined, "بطاقة منشأة على منصة بيكون")}
                </p>
                <h1 id="public-profile-title">{profile.business_name}</h1>
                <dl className="public-profile__fields">
                    {profile.sector ? (
                        <div>
                            <dt>{t("smes.sector", undefined, "القطاع")}</dt>
                            <dd>{profile.sector}</dd>
                        </div>
                    ) : null}
                    {profile.location_label ? (
                        <div>
                            <dt>{t("smes.location", undefined, "الموقع")}</dt>
                            <dd>{profile.location_label}</dd>
                        </div>
                    ) : null}
                    {profile.registration_status_label ? (
                        <div>
                            <dt>{t("smes.registration_status", undefined, "حالة التسجيل")}</dt>
                            <dd>{profile.registration_status_label}</dd>
                        </div>
                    ) : null}
                </dl>
                <p className="public-profile__note">
                    {t(
                        "public_profile.note",
                        undefined,
                        "هذه بطاقة تعريف عامة. البيانات المالية وبيانات التواصل الخاصة تبقى داخل المنصة.",
                    )}
                </p>
                <div className="public-profile__actions">
                    <Link className="btn btn-primary" href="/about">
                        {t("public_profile.about", undefined, "تعرّف على بيكون")}
                    </Link>
                    <Link className="btn btn-outline-secondary" href="/">
                        {t("public_profile.home", undefined, "الصفحة الرئيسية")}
                    </Link>
                </div>
            </section>
        </LandingLayout>
    );
}
