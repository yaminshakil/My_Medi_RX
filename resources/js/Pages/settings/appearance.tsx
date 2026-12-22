import { Head } from "@inertiajs/react";

import AppearanceTabs from "@/Components/appearance-tabs";
import HeadingSmall from "@/Components/heading-small";
import { type BreadcrumbItem } from "@/types";

import AppLayout from "@/Layouts/app-layout";
import SettingsLayout from "@/Layouts/settings/layout";
import { useText } from "@/lib/bilingual";

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: "Appearance settings",
        href: "/settings/appearance",
    },
];

export default function Appearance() {
    const { t } = useText();
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Appearance settings", "থিম সেটিংস")} />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title={t("Appearance settings", "থিম সেটিংস")}
                        description={t(
                            "Update your account's appearance settings",
                            "অ্যাপ দেখতে কেমন হবে তা বদলান",
                        )}
                    />
                    <AppearanceTabs />
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
