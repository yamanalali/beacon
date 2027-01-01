import { Link, router } from "@inertiajs/react";
import { useMemo, useState, type FormEvent } from "react";
import { ExportButton } from "../../Components/Data/ExportButton";
import { Pagination } from "../../Components/Data/Pagination";
import AppLayout from "../../Layouts/AppLayout";
import { PageHeader } from "../../Components/Common/PageHeader";
import { EmptyState } from "../../Components/Feedback/EmptyState";
import { SearchInput } from "../../Components/Navigation/SearchInput";
import { useT } from "../../Hooks/useT";
import { governorateLabels } from "../../lib/governorates";

type EnterpriseRow = {
    public_id: string;
    business_name: string;
    sector: string | null;
    location: string | null;
    owner_name: string | null;
    contact_name: string | null;
    contact_phone: string | null;
    contact_email: string | null;
    registration_status_label: string | null;
    programme_stage_label: string | null;
    archived?: boolean;
};

type Paginator = {
    data: EnterpriseRow[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page?: number;
    last_page?: number;
    total?: number;
    from?: number | null;
    to?: number | null;
};

function display(value: string | null | undefined): string {
    return value && value.trim() !== "" ? value : "—";
}

export default function Index({
    enterprises,
    filters,
    can_export = false,
}: {
    enterprises: Paginator;
    filters: { search: string };
    can_export?: boolean;
}) {
    const t = useT();
    const locationLabels = useMemo(() => governorateLabels(t), [t]);
    const [search, setSearch] = useState(filters.search ?? "");

    function locationLabel(location: string | null): string {
        if (!location) {
            return "—";
        }
        return locationLabels[location] ?? location;
    }

    function submitSearch(event: FormEvent) {
        event.preventDefault();
        router.get(
            "/enterprises",
            { search },
            { preserveState: true, replace: true },
        );
    }

    return (
        <AppLayout title={t("smes.title", undefined, "المنشآت")}>
            <div className="app-page">
                <div className="app-page-toolbar">
                    <PageHeader
                        title={t("smes.title", undefined, "المنشآت")}
                        description={t("smes.index_description", undefined, "ملفات المنشآت، ومتابعة الأعمال والتقدّم في مكان واحد.")}
                    />
                    <div className="d-flex flex-wrap gap-2">
                        {can_export ? (
                            <ExportButton baseUrl="/enterprises/export" formats={["csv", "xlsx"]} />
                        ) : null}
                        <Link
                            href="/enterprises/create"
                            className="btn btn-primary"
                        >
                            <i className="bi bi-plus-lg me-2" aria-hidden="true" />
                            {t("smes.create", undefined, "إضافة منشأة")}
                        </Link>
                    </div>
                </div>
                <form onSubmit={submitSearch} className="app-search-toolbar">
                    <div className="app-search-toolbar__field">
                        <SearchInput
                            id="enterprise-search"
                            label={t("smes.search_label", undefined, "البحث بالاسم أو الهاتف أو البريد")}
                            value={search}
                            onChange={setSearch}
                        />
                    </div>
                    <button type="submit" className="btn btn-primary">
                        <i className="bi bi-search me-2" aria-hidden="true" />
                        {t("common.search", undefined, "بحث")}
                    </button>
                </form>

                {enterprises.data.length === 0 ? (
                    <EmptyState title={t("smes.empty", undefined, "لا توجد منشآت حتى الآن")} />
                ) : (
                    <>
                        <div className="d-lg-none d-flex flex-column gap-3">
                            {enterprises.data.map((enterprise) => (
                                <article
                                    key={enterprise.public_id}
                                    className="border p-3"
                                    style={{
                                        background: "var(--app-surface, #fff)",
                                        borderColor: "var(--app-border, #e7e5e4)",
                                        borderRadius: "var(--app-radius, 0.75rem)",
                                    }}
                                >
                                    <Link
                                        href={`/enterprises/${enterprise.public_id}`}
                                        className="fw-semibold text-decoration-none"
                                        style={{ fontSize: "1.05rem" }}
                                    >
                                        {enterprise.business_name}
                                    </Link>
                                    {enterprise.archived ? (
                                        <div className="small text-body-secondary mt-1">
                                            {t("smes.archived", undefined, "مؤرشفة")}
                                        </div>
                                    ) : null}
                                    <dl className="row g-2 mt-2 mb-0 small">
                                        <div className="col-12">
                                            <dt className="text-body-secondary fw-normal">{t("smes.contact_name", undefined, "اسم جهة الاتصال")}</dt>
                                            <dd className="mb-0">{display(enterprise.contact_name || enterprise.owner_name)}</dd>
                                        </div>
                                        <div className="col-12">
                                            <dt className="text-body-secondary fw-normal">{t("smes.contact_phone", undefined, "هاتف التواصل")}</dt>
                                            <dd className="mb-0">
                                                {enterprise.contact_phone ? (
                                                    <a href={`tel:${enterprise.contact_phone}`} dir="ltr">{enterprise.contact_phone}</a>
                                                ) : "—"}
                                            </dd>
                                        </div>
                                        <div className="col-12">
                                            <dt className="text-body-secondary fw-normal">{t("smes.contact_email", undefined, "البريد الإلكتروني")}</dt>
                                            <dd className="mb-0">
                                                {enterprise.contact_email ? (
                                                    <a href={`mailto:${enterprise.contact_email}`}>{enterprise.contact_email}</a>
                                                ) : "—"}
                                            </dd>
                                        </div>
                                        <div className="col-6">
                                            <dt className="text-body-secondary fw-normal">{t("smes.location", undefined, "الموقع")}</dt>
                                            <dd className="mb-0">{locationLabel(enterprise.location)}</dd>
                                        </div>
                                        <div className="col-6">
                                            <dt className="text-body-secondary fw-normal">{t("smes.sector", undefined, "القطاع")}</dt>
                                            <dd className="mb-0">{display(enterprise.sector)}</dd>
                                        </div>
                                        <div className="col-6">
                                            <dt className="text-body-secondary fw-normal">{t("smes.registration_status", undefined, "حالة التسجيل")}</dt>
                                            <dd className="mb-0">{display(enterprise.registration_status_label)}</dd>
                                        </div>
                                        <div className="col-6">
                                            <dt className="text-body-secondary fw-normal">{t("smes.programme_stage", undefined, "مرحلة البرنامج")}</dt>
                                            <dd className="mb-0">{display(enterprise.programme_stage_label)}</dd>
                                        </div>
                                    </dl>
                                </article>
                            ))}
                        </div>
                        <div className="d-none d-lg-block table-responsive">
                            <table className="table align-middle">
                                <thead>
                                    <tr>
                                        <th>{t("smes.business_name", undefined, "اسم المنشأة")}</th>
                                        <th>{t("smes.contact_name", undefined, "اسم جهة الاتصال")}</th>
                                        <th>{t("smes.contact_phone", undefined, "هاتف التواصل")}</th>
                                        <th>{t("smes.contact_email", undefined, "البريد الإلكتروني")}</th>
                                        <th>{t("smes.location", undefined, "الموقع")}</th>
                                        <th>{t("smes.sector", undefined, "القطاع")}</th>
                                        <th>{t("smes.registration_status", undefined, "حالة التسجيل")}</th>
                                        <th>{t("smes.programme_stage", undefined, "مرحلة البرنامج")}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {enterprises.data.map((enterprise) => (
                                        <tr key={enterprise.public_id}>
                                            <td>
                                                <Link href={`/enterprises/${enterprise.public_id}`}>
                                                    {enterprise.business_name}
                                                </Link>
                                                {enterprise.owner_name ? (
                                                    <div className="small text-body-secondary">
                                                        {t("smes.owner_name", undefined, "اسم المالك")}: {enterprise.owner_name}
                                                    </div>
                                                ) : null}
                                            </td>
                                            <td>{display(enterprise.contact_name)}</td>
                                            <td>
                                                {enterprise.contact_phone ? (
                                                    <a href={`tel:${enterprise.contact_phone}`} dir="ltr">{enterprise.contact_phone}</a>
                                                ) : "—"}
                                            </td>
                                            <td>
                                                {enterprise.contact_email ? (
                                                    <a href={`mailto:${enterprise.contact_email}`}>{enterprise.contact_email}</a>
                                                ) : "—"}
                                            </td>
                                            <td>{locationLabel(enterprise.location)}</td>
                                            <td>{display(enterprise.sector)}</td>
                                            <td>{display(enterprise.registration_status_label)}</td>
                                            <td>{display(enterprise.programme_stage_label)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {typeof enterprises.total === "number" && enterprises.total > 0 ? (
                            <p className="text-muted small mt-3 mb-0 text-center">
                                {t(
                                    "smes.index_count",
                                    {
                                        from: String(enterprises.from ?? 1),
                                        to: String(enterprises.to ?? enterprises.data.length),
                                        total: String(enterprises.total),
                                    },
                                    "عرض {from}–{to} من أصل {total}",
                                )}
                            </p>
                        ) : null}
                        <Pagination links={enterprises.links} />
                    </>
                )}
            </div>
        </AppLayout>
    );
}
