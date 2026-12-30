import { useForm, usePage } from "@inertiajs/react";
import AppLayout from "../../Layouts/AppLayout";
import { PageHeader } from "../../Components/Common/PageHeader";
import { SectionCard } from "../../Components/Common/SectionCard";
import { EmptyState } from "../../Components/Feedback/EmptyState";

type Application = {
    public_id: string;
    name: string;
    email: string;
    phone: string | null;
    business_name: string;
    city: string | null;
    notes: string | null;
    plan: string | null;
    status: string;
    status_label: string;
    review_note: string | null;
    created_at: string | null;
};

function DecisionForm({ application }: { application: Application }) {
    const form = useForm({ decision: "approved", review_note: "" });
    const closed = application.status === "approved" || application.status === "rejected";

    return (
        <form
            className="mt-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/admin/registration-applications/${application.public_id}`, { preserveScroll: true });
            }}
        >
            <div className="row g-2">
                <div className="col-12 col-md-4">
                    <label className="form-label" htmlFor={`decision-${application.public_id}`}>القرار</label>
                    <select
                        id={`decision-${application.public_id}`}
                        className="form-select"
                        style={{ minHeight: 48 }}
                        value={form.data.decision}
                        disabled={closed}
                        onChange={(event) => form.setData("decision", event.target.value)}
                    >
                        <option value="approved">موافقة</option>
                        <option value="rejected">رفض</option>
                        <option value="needs_completion">استكمال بيانات</option>
                    </select>
                </div>
                <div className="col-12 col-md-8">
                    <label className="form-label" htmlFor={`note-${application.public_id}`}>ملاحظة للعميل</label>
                    <input
                        id={`note-${application.public_id}`}
                        className="form-control"
                        style={{ minHeight: 48 }}
                        value={form.data.review_note}
                        disabled={closed}
                        onChange={(event) => form.setData("review_note", event.target.value)}
                    />
                    {form.errors.review_note ? <div className="text-danger small">{form.errors.review_note}</div> : null}
                </div>
            </div>
            {!closed ? (
                <button className="btn btn-primary mt-3" style={{ minHeight: 48 }} disabled={form.processing}>
                    حفظ القرار وإشعار العميل
                </button>
            ) : null}
        </form>
    );
}

export default function RegistrationApplications({ applications }: { applications: { data: Application[] } }) {
    const flash = (usePage().props as { flash?: { success?: string; invitation_link?: string } }).flash;

    return (
        <AppLayout title="طلبات الانضمام">
            <div className="app-page d-flex flex-column gap-3">
                <PageHeader title="طلبات الانضمام" description="طلب الانضمام من العميل، والقرار من بيكون: موافقة أو رفض أو استكمال بيانات، مع إشعار العميل." />
                {flash?.success ? <div className="alert alert-success mb-0">{flash.success}</div> : null}
                {flash?.invitation_link ? (
                    <div className="alert alert-info mb-0">
                        رابط إنشاء الحساب: <bdi dir="ltr">{flash.invitation_link}</bdi>
                    </div>
                ) : null}
                {applications.data.length === 0 ? (
                    <EmptyState title="لا توجد طلبات انضمام" icon="bi-person-plus" />
                ) : (
                    applications.data.map((application) => (
                        <SectionCard key={application.public_id} title={application.business_name}>
                            <dl className="row mb-0">
                                <dt className="col-4">مقدم الطلب</dt><dd className="col-8">{application.name}</dd>
                                <dt className="col-4">البريد</dt><dd className="col-8"><bdi dir="ltr">{application.email}</bdi></dd>
                                <dt className="col-4">الهاتف</dt><dd className="col-8">{application.phone ?? "—"}</dd>
                                <dt className="col-4">المدينة</dt><dd className="col-8">{application.city ?? "—"}</dd>
                                <dt className="col-4">الباقة</dt><dd className="col-8">{application.plan ?? "—"}</dd>
                                <dt className="col-4">الحالة</dt><dd className="col-8">{application.status_label}</dd>
                                {application.notes ? <><dt className="col-4">ملاحظات الطلب</dt><dd className="col-8">{application.notes}</dd></> : null}
                                {application.review_note ? <><dt className="col-4">ملاحظة بيكون</dt><dd className="col-8">{application.review_note}</dd></> : null}
                            </dl>
                            <DecisionForm application={application} />
                        </SectionCard>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
