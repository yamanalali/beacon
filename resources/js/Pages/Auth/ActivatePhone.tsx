import { Link, useForm } from "@inertiajs/react";
import { FormEvent } from "react";
import { TextInput } from "../../Components/Forms/TextInput";
import { useT } from "../../Hooks/useT";
import { GuestAuthLayout } from "./GuestAuthLayout";

export default function ActivatePhone() {
    const t = useT();
    const form = useForm({ phone: "" });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post("/activate");
    }

    return (
        <GuestAuthLayout title={t("auth.activate.title", undefined, "تفعيل الحساب")}>
            <p className="mb-3">
                {t(
                    "auth.activate.phone_intro",
                    undefined,
                    "أدخل رقم هاتف المنشأة المسجّل لدى بيكون. إذا وُجدت المنشأة، تختار بعدها البريد وكلمة المرور.",
                )}
            </p>
            <form onSubmit={submit} noValidate>
                <TextInput
                    id="phone"
                    name="phone"
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel"
                    label={t("auth.activate.phone", undefined, "رقم الهاتف")}
                    value={form.data.phone}
                    error={form.errors.phone}
                    onChange={(value) => form.setData("phone", value)}
                    required
                />
                <button type="submit" className="btn btn-primary w-100" style={{ minHeight: "48px" }} disabled={form.processing}>
                    {t("auth.activate.continue", undefined, "متابعة")}
                </button>
                <p className="mt-3 mb-0">
                    <Link href="/login">{t("auth.login.title", undefined, "تسجيل الدخول")}</Link>
                </p>
            </form>
        </GuestAuthLayout>
    );
}
