import { Head, Link } from "@inertiajs/react";
import { useT } from "../../Hooks/useT";
import "../../../css/public-profile-print.css";

type Props = {
    business_name: string;
    url: string;
    qr_svg: string;
    back_url: string;
};

export default function Print({ business_name, url, qr_svg, back_url }: Props) {
    const t = useT();

    return (
        <div className="qr-print">
            <Head title={t("smes.public.print_title", undefined, "طباعة رمز المنشأة")} />
            <div className="qr-print__toolbar">
                <Link href={back_url} className="btn btn-outline-secondary">
                    {t("smes.public.back", undefined, "العودة إلى ملف المنشأة")}
                </Link>
                <button type="button" className="btn btn-primary" onClick={() => window.print()}>
                    {t("smes.public.print", undefined, "طباعة الرمز")}
                </button>
            </div>
            <article className="qr-print__sheet" aria-labelledby="qr-print-title">
                <img
                    className="qr-print__logo"
                    src="/images/brand/beacon-logo.png"
                    alt={t("common.app_name", undefined, "بيكون")}
                    width={220}
                    height={119}
                />
                <h1 id="qr-print-title">{business_name}</h1>
                <div className="qr-print__code" dangerouslySetInnerHTML={{ __html: qr_svg }} />
                <p className="qr-print__hint">
                    {t("smes.public.print_hint", undefined, "امسح الرمز لفتح بطاقة المنشأة على منصة بيكون.")}
                </p>
                <p className="qr-print__url" dir="ltr">
                    {url}
                </p>
            </article>
        </div>
    );
}
