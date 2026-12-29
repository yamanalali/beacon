import { useForm } from "@inertiajs/react";
import { useT } from "../../Hooks/useT";
import { TextInput } from "../Forms/TextInput";

export function DocumentUploader({ enterpriseId, transactionId }: { enterpriseId: string; transactionId?: string }) {
    const t = useT();
    const form = useForm<{ file: File | null; title: string; transaction: string; document_type: string }>({
        file: null,
        title: "",
        transaction: transactionId ?? "",
        document_type: "",
    });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(`/enterprises/${enterpriseId}/documents`, {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => form.reset("file", "title"),
                });
            }}
        >
            <div className="app-upload-zone mb-3">
                <span className="app-upload-zone__icon"><i className="bi bi-cloud-arrow-up" aria-hidden="true" /></span>
                <p className="fw-semibold mb-1">{t("documents.add_to_profile", undefined, "أضف وثيقة إلى ملف منشأتك")}</p>
                <label htmlFor="document_file" className="form-label mb-1 fw-semibold">
                    {t("documents.file_hint", undefined, "الملف (صورة أو PDF، حتى 10 ميغابايت)")}
                </label>
                <input
                    id="document_file"
                    type="file"
                    accept="image/jpeg,image/png,image/webp,application/pdf"
                    className={`form-control app-file-input${form.errors.file ? " is-invalid" : ""}`}
                    style={{ minHeight: "48px", fontSize: "16px" }}
                    aria-invalid={form.errors.file ? true : undefined}
                    aria-describedby={form.errors.file ? "document-file-error" : undefined}
                    onChange={(event) => form.setData("file", event.target.files?.[0] ?? null)}
                />
                {form.errors.file ? (
                    <div id="document-file-error" className="invalid-feedback d-block" role="alert">
                        {form.errors.file}
                    </div>
                ) : null}
            </div>
            <div className="mb-3">
                <label htmlFor="document_type" className="form-label fw-semibold">
                    {t("documents.type", undefined, "نوع المستند")}
                </label>
                <select
                    id="document_type"
                    className="form-select"
                    style={{ minHeight: "48px", fontSize: "16px" }}
                    value={form.data.document_type}
                    onChange={(event) => form.setData("document_type", event.target.value)}
                    required
                >
                    <option value="">{t("documents.choose_type", undefined, "اختر نوع المستند")}</option>
                    <option value="invoice">{t("documents.type.invoice", undefined, "فاتورة")}</option>
                    <option value="receipt">{t("documents.type.receipt", undefined, "إيصال")}</option>
                    <option value="license">{t("documents.type.license", undefined, "ترخيص")}</option>
                </select>
                {form.errors.document_type ? <div className="text-danger small mt-1">{form.errors.document_type}</div> : null}
            </div>
            <TextInput
                id="document_title"
                name="title"
                label={t("documents.title_optional", undefined, "عنوان المستند (اختياري)")}
                value={form.data.title}
                onChange={(value) => form.setData("title", value)}
                error={form.errors.title}
            />
            {form.progress ? (
                <div className="progress mb-3" role="progressbar" aria-label={t("documents.upload_progress", undefined, "جارٍ الرفع")} aria-valuenow={form.progress.percentage ?? 0}>
                    <div className="progress-bar" style={{ width: `${form.progress.percentage ?? 0}%` }} />
                </div>
            ) : null}
            <button type="submit" className="btn btn-primary" style={{ minHeight: "48px" }} disabled={form.processing || form.data.file === null}>
                <i className="bi bi-upload me-2" aria-hidden="true" />
                {form.processing ? t("documents.uploading", undefined, "جارٍ الرفع...") : t("documents.upload", undefined, "رفع المستند")}
            </button>
        </form>
    );
}
