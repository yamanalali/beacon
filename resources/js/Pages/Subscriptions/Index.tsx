import { Link, router, useForm, usePage } from "@inertiajs/react";
import AppLayout from "../../Layouts/AppLayout";
import { PageHeader } from "../../Components/Common/PageHeader";
import { SectionCard } from "../../Components/Common/SectionCard";
import { Pager, type PaginatedProps } from "../../Components/Ai/aiShared";

type SubscriptionRow = { id: number; enterprise: string | null; enterprise_public_id: string | null; status_label: string; plan: string | null; free_until: string | null; pending_payments: number };

type Props = {
    subscriptions: PaginatedProps<SubscriptionRow>;
    bank_account: string;
    referral_summary_months: number;
    pendingPayments: { id: number; enterprise: string | null; plan: string | null; amount: string; currency: string; method: string; purpose?: string; reference: string | null }[];
};

export default function Index({ subscriptions, bank_account, referral_summary_months, pendingPayments }: Props) {
    const flash = (usePage().props as { flash?: { success?: string } }).flash;
    const settings = useForm({ bank_account_details: bank_account, referral_summary_months: String(referral_summary_months) });

    return (
        <AppLayout title="الاشتراكات">
            <div className="app-page d-flex flex-column gap-3">
                <PageHeader title="الاشتراكات" description="متابعة اشتراكات المنشآت وتأكيد استلام الدفعات." />
                {flash?.success ? <div className="alert alert-success mb-0">{flash.success}</div> : null}
                <SectionCard title="إعدادات الدفع وحزمة الإحالة">
                    <form onSubmit={(event) => { event.preventDefault(); settings.post("/admin/subscriptions/settings", { preserveScroll: true }); }}>
                        <label className="form-label" htmlFor="bank-account">حساب بيكون البنكي</label>
                        <textarea id="bank-account" className="form-control mb-3" rows={3} value={settings.data.bank_account_details} onChange={(e) => settings.setData("bank_account_details", e.target.value)} />
                        <label className="form-label" htmlFor="referral-months">عدد أشهر السجلات المالية داخل حزمة الإحالة</label>
                        <select id="referral-months" className="form-select mb-3" value={settings.data.referral_summary_months} onChange={(e) => settings.setData("referral_summary_months", e.target.value)}>
                            <option value="3">3 أشهر</option>
                            <option value="6">6 أشهر</option>
                            <option value="12">12 شهراً</option>
                        </select>
                        <button className="btn btn-primary" style={{ minHeight: 48 }} disabled={settings.processing}>حفظ الإعدادات</button>
                    </form>
                </SectionCard>
                <SectionCard title="دفعات بانتظار التأكيد">
                    {pendingPayments.length === 0 ? <p className="mb-0">لا توجد دفعات بانتظار التأكيد.</p> : (
                        <ul className="list-group list-group-flush">
                            {pendingPayments.map((payment) => (
                                <li key={payment.id} className="list-group-item px-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <span>{payment.enterprise} · {payment.plan} · {payment.amount} {payment.currency} · {payment.method}{payment.purpose ? ` · ${payment.purpose}` : ""}{payment.reference ? ` · ${payment.reference}` : ""}</span>
                                    <button className="btn btn-primary btn-sm" style={{ minHeight: 44 }} onClick={() => router.post(`/admin/subscription-payments/${payment.id}/confirm`, {}, { preserveScroll: true })}>
                                        تأكيد استلام الدفع
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <SectionCard title="اشتراكات المنشآت">
                    {subscriptions.data.length === 0 ? <p className="mb-0">لا توجد اشتراكات مسجّلة.</p> : (
                        <>
                            <ul className="list-group list-group-flush">
                                {subscriptions.data.map((item) => (
                                    <li key={item.id} className="list-group-item px-0 d-flex flex-wrap justify-content-between gap-2">
                                        <span>
                                            {item.enterprise_public_id ? <Link href={`/enterprises/${item.enterprise_public_id}/subscription`}>{item.enterprise}</Link> : item.enterprise}
                                            {" · "}{item.status_label}{item.plan ? ` · ${item.plan}` : ""}
                                            {item.pending_payments > 0 ? ` · دفعات معلّقة: ${item.pending_payments}` : ""}
                                        </span>
                                        {item.free_until ? <span>السنة المجانية حتى <bdi dir="ltr">{item.free_until}</bdi></span> : null}
                                    </li>
                                ))}
                            </ul>
                            <Pager meta={subscriptions.meta} links={subscriptions.links} />
                        </>
                    )}
                </SectionCard>
            </div>
        </AppLayout>
    );
}
