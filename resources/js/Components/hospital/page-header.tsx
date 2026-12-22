import { fieldClass } from "@/Components/patient/ui";
import { useText } from "@/lib/bilingual";
import { router } from "@inertiajs/react";
import { type ReactNode } from "react";

export type HospitalOption = { id: number; hospital_name: string };

export type Paginated<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

/** Title of a hospital page. Administrators also choose which hospital they look at. */
export default function HospitalPageHeader({
    title,
    hospital,
    hospitals,
    url,
    children,
}: {
    title: string;
    hospital: HospitalOption | null;
    hospitals: HospitalOption[];
    url: string;
    children?: ReactNode;
}) {
    const { t } = useText();

    return (
        <header className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h1 className="text-2xl font-semibold text-foreground">
                    {title}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {hospital?.hospital_name ??
                        t(
                            "Choose a hospital to continue.",
                            "এগোতে একটি হাসপাতাল বেছে নিন।",
                        )}
                </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {hospitals.length > 0 && (
                    <select
                        aria-label={t("Hospital", "হাসপাতাল")}
                        className={`${fieldClass} w-auto max-w-full`}
                        value={hospital?.id ?? ""}
                        onChange={(event) =>
                            router.get(
                                url,
                                event.target.value
                                    ? { hospital_id: event.target.value }
                                    : {},
                            )
                        }
                    >
                        <option value="">
                            {t("Choose hospital", "হাসপাতাল বেছে নিন")}
                        </option>
                        {hospitals.map((option) => (
                            <option key={option.id} value={option.id}>
                                {option.hospital_name}
                            </option>
                        ))}
                    </select>
                )}
                {children}
            </div>
        </header>
    );
}
