import { Link, useForm } from "@inertiajs/react";
import { FormEvent } from "react";
import { TextInput } from "../../Components/Forms/TextInput";
import { useT } from "../../Hooks/useT";
import { GuestAuthLayout } from "./GuestAuthLayout";

export default function ActivateAccount({ business_name }: { business_name: string }) {
    const t = useT();
    const form = useForm({
        email: "",
        password: "",
        password_confirmation: "",
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post("/activate/account");
    }

    return (
        <GuestAuthLayout title={t("auth.activate.account_title", undefined, "إنشاء بيانات الدخول")}>
            <p className="mb-3">
                {t("auth.activate.found", { name: business_name }, `تم العثور على المنشأة: ${business_name}`)}
            </p>
            <p className="mb-3">
                {t(
                    "auth.activate.save_hint",
                    undefined,
                    "احفظ البريد وكلمة المرور قبل الخروج. إذا غادرت الصفحة قبل الحفظ، أدخل رقم الهاتف من جديد.",
                )}
            </p>
            <form onSubmit={submit} noValidate>
                <TextInput
                    id="email"
                    name="email"
                    type="email"
                    autoComplete="username"
                    label={t("auth.login.email", undefined, "البريد الإلكتروني")}
                    value={form.data.email}
                    error={form.errors.email}
                    onChange={(value) => form.setData("email", value)}
                    required
                />
                <TextInput
                    id="password"
                    name="password"
                    type="password"
                    autoComplete="new-password"
                    label={t("auth.activate.password", undefined, "كلمة المرور (6 أحرف على الأقل)")}
                    value={form.data.password}
                    error={form.errors.password}
                    onChange={(value) => form.setData("password", value)}
                    required
                />
                <TextInput
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    autoComplete="new-password"
                    label={t("auth.reset.confirm", undefined, "تأكيد كلمة المرور")}
                    value={form.data.password_confirmation}
                    error={form.errors.password_confirmation}
                    onChange={(value) => form.setData("password_confirmation", value)}
                    required
                />
                <button type="submit" className="btn btn-primary w-100" style={{ minHeight: "48px" }} disabled={form.processing}>
                    {t("auth.activate.save", undefined, "حفظ بيانات الدخول")}
                </button>
                <p className="mt-3 mb-0">
                    <Link href="/activate">{t("auth.activate.change_phone", undefined, "تغيير رقم الهاتف")}</Link>
                </p>
            </form>
        </GuestAuthLayout>
    );
}
