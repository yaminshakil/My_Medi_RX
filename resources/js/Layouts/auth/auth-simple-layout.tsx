import AppearanceToggleDropdown from "@/Components/appearance-dropdown";
import LanguageSwitcher from "@/Components/LanguageSwitcher";
import { Link, usePage } from "@inertiajs/react";
import { type PropsWithChildren } from "react";

interface AuthLayoutProps {
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: PropsWithChildren<AuthLayoutProps>) {
    const { appSettings } = usePage().props as {
        appSettings: Record<string, string>;
    };
    const logoUrl = appSettings?.logo
        ? `/storage/${appSettings.logo}`
        : "/default/logo.png";

    return (
        <div
            className="relative flex min-h-svh flex-col items-center justify-center bg-background bg-cover bg-center bg-no-repeat p-4 pt-18 sm:p-6 sm:pt-18 md:p-10"
            style={{
                backgroundImage: `url('/images/bg.jpg')`,
            }}
        >
            {/* Softens the photo so the form stays the focus, darker in dark mode. */}
            <div
                aria-hidden="true"
                className="absolute inset-0 bg-gradient-to-br from-blue-950/35 via-slate-900/20 to-blue-900/40 dark:from-black/75 dark:via-black/65 dark:to-blue-950/75"
            />

            <div className="absolute top-4 right-4 z-10 flex gap-1 rounded-md bg-card/90 text-foreground shadow-sm backdrop-blur">
                <LanguageSwitcher />
                <AppearanceToggleDropdown />
            </div>

            <div className="relative w-full max-w-md rounded-2xl border border-border bg-card/95 p-6 text-card-foreground shadow-[var(--shadow-card)] backdrop-blur sm:p-8">
                <div className="flex flex-col">
                    <div className="flex flex-col items-center">
                        <Link
                            href="/"
                            className="flex flex-col items-center gap-2 font-medium"
                        >
                            <div
                                className="mb-2 flex w-36 items-center justify-center overflow-hidden rounded-xl p-2 shadow-sm ring-1 ring-black/5"
                                style={{ backgroundColor: "#ffffff" }}
                            >
                                <img
                                    src={logoUrl}
                                    alt="MediRx"
                                    className="h-auto w-full"
                                />
                            </div>
                            <span className="sr-only">{title}</span>
                        </Link>

                        {(title || description) && (
                            <div className="space-y-1 text-center">
                                {title && (
                                    <h1 className="text-xl font-semibold text-foreground">
                                        {title}
                                    </h1>
                                )}
                                {description && (
                                    <p className="text-sm text-muted-foreground">
                                        {description}
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
