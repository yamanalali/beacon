import { useForm } from "@inertiajs/react";
import type { FormEvent } from "react";
import { TextInput } from "../../Components/Forms/TextInput";
import { GuestAuthLayout } from "./GuestAuthLayout";

type Application = {
    name: string;
    email: string;
    phone: string | null;
    business_name: string;
    city: string | null;
    notes: string | null;
    review_note: string | null;
};

export default function CompleteRegistration({ token, application }: { token: string; application: Application }) {
    const form = useForm({
        name: application.name,
        phone: application.phone ?? "",
        business_name: application.business_name,
        city: application.city ?? "",
        notes: application.notes ?? "",
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(`/register/complete/${token}`);
    }

    return (
        <GuestAuthLayout title="استكمال بيانات طلب الانضمام" eyebrow="طلب الانضمام" intro="طلبت بيكون استكمال البيانات التالية.">
            {application.review_note ? <div className="alert alert-warning">{application.review_note}</div> : null}
            <form onSubmit={submit}>
                <TextInput id="name" name="name" label="الاسم" value={form.data.name} onChange={(value) => form.setData("name", value)} error={form.errors.name} required />
                <p className="small text-body-secondary">البريد الإلكتروني: <bdi dir="ltr">{application.email}</bdi></p>
                <TextInput id="phone" name="phone" label="الهاتف" value={form.data.phone} onChange={(value) => form.setData("phone", value)} error={form.errors.phone} />
                <TextInput id="business_name" name="business_name" label="اسم المنشأة" value={form.data.business_name} onChange={(value) => form.setData("business_name", value)} error={form.errors.business_name} required />
                <TextInput id="city" name="city" label="المدينة" value={form.data.city} onChange={(value) => form.setData("city", value)} error={form.errors.city} />
                <div className="mb-3">
                    <label htmlFor="notes" className="form-label">ملاحظات</label>
                    <textarea id="notes" className="form-control" rows={3} value={form.data.notes} onChange={(event) => form.setData("notes", event.target.value)} />
                </div>
                <button className="btn btn-primary w-100" style={{ minHeight: 48 }} disabled={form.processing}>إرسال البيانات المستكملة</button>
            </form>
        </GuestAuthLayout>
    );
}
