import { useForm, usePage } from "@inertiajs/react";
import AppLayout from "../../Layouts/AppLayout";
import { PageHeader } from "../../Components/Common/PageHeader";
import { SectionCard } from "../../Components/Common/SectionCard";

type Plan = {
    id: number;
    name: string;
    monthly_price: string;
    annual_price: string;
    currency: string;
    operation_limit: number | null;
    difference: string;
};

type Props = {
    enterprise: { public_id: string; business_name: string };
    subscription: {
        status_label: string;
        in_free_year: boolean;
        is_lifetime: boolean;
        needs_plan: boolean;
        free_until: string | null;
        plan: string | null;
        plan_id: number | null;
        pending_plan: string | null;
        period_ends_on: string | null;
        access_until: string | null;
        operations_used: number;
        operation_limit: number | null;
        user_limit: number;
        payer: string;
    };
    plans: Plan[];
    payments: { id: number; amount: string; currency: string; method: string; purpose?: string; status_label: string; plan: string | null; reference: string | null }[];
    bank_account: string;
};

export default function Show({ enterprise, subscription, plans, payments, bank_account }: Props) {
    const flash = (usePage().props as { flash?: { success?: string } }).flash;
    const payment = useForm({
        subscription_plan_id: subscription.plan_id ? String(subscription.plan_id) : (plans[0]?.id ? String(plans[0].id) : ""),
        billing_cycle: "monthly",
        method: "offline",
        payer: "mixed",
        reference: "",
    });
    const change = useForm({
        subscription_plan_id: plans[0]?.id ? String(plans[0].id) : "",
        timing: "immediate",
    });
    const cancel = useForm({});
    const base = `/enterprises/${enterprise.public_id}/subscription`;

    return (
        <AppLayout title="الاشتراك">
            <div className="app-page d-flex flex-column gap-3">
                <PageHeader title="الاشتراك" description={enterprise.business_name} />
                {flash?.success ? <div className="alert alert-success mb-0">{flash.success}</div> : null}
                <SectionCard title="حالة الاشتراك">
                    <p className="mb-1"><strong>{subscription.status_label}</strong></p>
                    {subscription.is_lifetime ? <p className="mb-1">هذه المنشأة مفعّلة مدى الحياة بكامل الخدمات.</p> : null}
                    {subscription.needs_plan ? <p className="mb-1">اختر باقة وسجّل الدفع. تُفعَّل الخدمة بعد تأكيد بيكون لاستلام المبلغ.</p> : null}
                    {subscription.free_until && !subscription.is_lifetime ? <p className="mb-1">نهاية السنة المجانية: <bdi dir="ltr">{subscription.free_until}</bdi></p> : null}
                    <p className="mb-1">الباقة: {subscription.plan ?? (subscription.is_lifetime ? "كامل الخدمات" : "لم تُختر باقة بعد")}</p>
                    {subscription.pending_plan ? <p className="mb-1">الباقة من دورة الفوترة التالية: {subscription.pending_plan}</p> : null}
                    {subscription.period_ends_on ? <p className="mb-1">نهاية المدة الحالية: <bdi dir="ltr">{subscription.period_ends_on}</bdi></p> : null}
                    <p className="mb-1">العمليات المستخدمة في المدة الحالية: {subscription.operations_used}{subscription.operation_limit ? ` من ${subscription.operation_limit}` : ""}</p>
                    <p className="mb-0">عدد المستخدمين: {subscription.user_limit} لكل عميل</p>
                </SectionCard>

                <SectionCard title="الباقات">
                    <div className="row g-3">
                        {plans.map((plan) => (
                            <div className="col-12 col-md-6" key={plan.id}>
                                <div className="border rounded-3 p-3 h-100">
                                    <h3 className="h6">{plan.name}</h3>
                                    <p className="mb-1">شهرياً: {plan.monthly_price} {plan.currency}</p>
                                    <p className="mb-0">سنوياً مع خصم شهرين: {plan.annual_price} {plan.currency}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </SectionCard>

                {subscription.is_lifetime ? null : (
                <SectionCard title="الدفع">
                    <p>الدفع أوفلاين أو بتحويل بنكي أونلاين إلى حساب بيكون. يُفعَّل الاشتراك بعد تأكيد استلام المبلغ.</p>
                    <p className="mb-3">{bank_account ? <>حساب بيكون البنكي: {bank_account}</> : "سيتم تزويد بيانات حساب بيكون البنكي."}</p>
                    <form onSubmit={(event) => { event.preventDefault(); payment.post(`${base}/payments`, { preserveScroll: true }); }}>
                        <label className="form-label" htmlFor="payment-plan">الباقة</label>
                        <select id="payment-plan" className="form-select mb-3" value={payment.data.subscription_plan_id} onChange={(e) => payment.setData("subscription_plan_id", e.target.value)}>
                            {plans.map((plan) => <option key={plan.id} value={plan.id}>{plan.name}</option>)}
                        </select>
                        <label className="form-label" htmlFor="billing-cycle">دورة الفوترة</label>
                        <select id="billing-cycle" className="form-select mb-3" value={payment.data.billing_cycle} onChange={(e) => payment.setData("billing_cycle", e.target.value)}>
                            <option value="monthly">شهري</option>
                            <option value="annual">سنوي</option>
                        </select>
                        <label className="form-label" htmlFor="payment-method">طريقة الدفع</label>
                        <select id="payment-method" className="form-select mb-3" value={payment.data.method} onChange={(e) => payment.setData("method", e.target.value)}>
                            <option value="offline">أوفلاين</option>
                            <option value="online">تحويل بنكي أونلاين</option>
                        </select>
                        <label className="form-label" htmlFor="payer">من يدفع؟</label>
                        <select id="payer" className="form-select mb-3" value={payment.data.payer} onChange={(e) => payment.setData("payer", e.target.value)}>
                            <option value="mixed">مزيج</option>
                            <option value="enterprise">المنشأة</option>
                            <option value="beacon">بيكون أو الجهة المموّلة</option>
                        </select>
                        <label className="form-label" htmlFor="reference">مرجع التحويل</label>
                        <input id="reference" className="form-control mb-3" value={payment.data.reference} onChange={(e) => payment.setData("reference", e.target.value)} />
                        <button className="btn btn-primary" style={{ minHeight: 48 }} disabled={payment.processing}>تسجيل الدفع</button>
                    </form>
                    {payments.length > 0 ? (
                        <ul className="list-group list-group-flush mt-3">
                            {payments.map((item) => (
                                <li className="list-group-item px-0" key={item.id}>
                                    {item.plan} · {item.amount} {item.currency} · {item.method}{item.purpose ? ` · ${item.purpose}` : ""} · {item.status_label}
                                </li>
                            ))}
                        </ul>
                    ) : null}
                </SectionCard>
                )}

                {subscription.is_lifetime ? null : (
                <SectionCard title="تغيير الباقة أو الإلغاء">
                    <form onSubmit={(event) => { event.preventDefault(); change.post(`${base}/plan`, { preserveScroll: true }); }}>
                        <label className="form-label" htmlFor="change-plan">الباقة الجديدة</label>
                        <select id="change-plan" className="form-select mb-3" value={change.data.subscription_plan_id} onChange={(e) => change.setData("subscription_plan_id", e.target.value)}>
                            {plans.map((plan) => <option key={plan.id} value={plan.id}>{plan.name} — فرق السعر {plan.difference} {plan.currency}</option>)}
                        </select>
                        <label className="form-label" htmlFor="change-timing">توقيت التغيير</label>
                        <select id="change-timing" className="form-select mb-3" value={change.data.timing} onChange={(e) => change.setData("timing", e.target.value)}>
                            <option value="immediate">ترقية فورية مع فرق السعر</option>
                            <option value="next_cycle">تغيير من دورة الفوترة التالية</option>
                        </select>
                        <button className="btn btn-outline-primary" style={{ minHeight: 48 }} disabled={change.processing}>حفظ تغيير الباقة</button>
                    </form>
                    <button
                        type="button"
                        className="btn btn-outline-danger mt-3"
                        style={{ minHeight: 48 }}
                        disabled={cancel.processing}
                        onClick={() => {
                            if (window.confirm("إلغاء الاشتراك؟ تبقى الخدمة حتى نهاية المدة الشهرية للباقة، وتبقى بيانات المنشأة محفوظة.")) {
                                cancel.post(`${base}/cancel`, { preserveScroll: true });
                            }
                        }}
                    >
                        إلغاء الاشتراك
                    </button>
                </SectionCard>
                )}
            </div>
        </AppLayout>
    );
}
