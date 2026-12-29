import { Link, router } from "@inertiajs/react";
import { useState, type FormEvent } from "react";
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

const locationLabels: Record<string, string> = {
    ...governorateLabels((key, _replacements, fallback) => {
        if (typeof document !== "undefined" && document.documentElement.lang === "en") {
            return fallback ?? key;
        }
        return fallback ?? key;
    }),
};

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
    const [search, setSearch] = useState(filters.search ?? "");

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
                            label={t("smes.search_label", undefined, "البحث باسم المنشأة")}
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
                                <a
                                    key={enterprise.public_id}
                                    href={`/enterprises/${enterprise.public_id}`}
                                    className="text-decoration-none border p-3"
                                    style={{
                                        background: "var(--app-surface, #fff)",
                                        borderColor:
                                            "var(--app-border, #e7e5e4)",
                                        borderRadius:
                                            "var(--app-radius, 0.75rem)",
                                        color: "inherit",
                                    }}
                                >
                                    <div
                                        className="fw-semibold"
                                        style={{ fontSize: "1.05rem" }}
                                    >
                                        {enterprise.business_name}
                                    </div>
                                    <div
                                        className="mt-2"
                                        style={{
                                            color: "var(--app-text-muted, #57534e)",
                                        }}
                                    >
                                        الموقع:{" "}
                                        {enterprise.location
                                            ? (locationLabels[
                                                  enterprise.location
                                              ] ?? enterprise.location)
                                            : "—"}
                                    </div>
                                    <div
                                        style={{
                                            color: "var(--app-text-muted, #57534e)",
                                        }}
                                    >
                                        القطاع: {enterprise.sector ?? "—"}
                                    </div>
                                </a>
                            ))}
                        </div>
                        <div className="d-none d-lg-block table-responsive">
                            <table className="table align-middle">
                                <thead>
                                    <tr>
                                        <th>المنشأة</th>
                                        <th>الموقع</th>
                                        <th>القطاع</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {enterprises.data.map((enterprise) => (
                                        <tr key={enterprise.public_id}>
                                            <td>
                                                <a
                                                    href={`/enterprises/${enterprise.public_id}`}
                                                >
                                                    {enterprise.business_name}
                                                </a>
                                            </td>
                                            <td>
                                                {enterprise.location
                                                    ? (locationLabels[
                                                          enterprise.location
                                                      ] ?? enterprise.location)
                                                    : "—"}
                                            </td>
                                            <td>{enterprise.sector ?? "—"}</td>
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
