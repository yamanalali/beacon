export function PageHeader({
    title,
    description,
}: {
    title: string;
    description?: string;
}) {
    return (
        <header className="app-page-header">
            {/* Mobile chrome already shows the page title in MobileAppHeader — avoid a duplicate H1. */}
            <h1 className="d-none d-lg-block">{title}</h1>
            {description ? <p>{description}</p> : null}
        </header>
    );
}
