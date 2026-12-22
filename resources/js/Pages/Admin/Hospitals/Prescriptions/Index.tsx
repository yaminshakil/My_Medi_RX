import Panel from "@/Components/dashboard/Panel";
import { MedicineList } from "@/Components/hospital/medicine-list";
import HospitalPageHeader, {
    type HospitalOption,
    type Paginated,
} from "@/Components/hospital/page-header";
import { Pagination } from "@/Components/pagination";
import { Field, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head, Link, router } from "@inertiajs/react";
import { Eye, FolderOpen, Search } from "lucide-react";
import { useState } from "react";

type Row = {
    uuid: string;
    number: string | null;
    date: string | null;
    doctor: string | null;
    diagnosis: string | null;
    medicines: { name: string; how: string }[];
    patient: { uuid: string; name: string; phone: string | null };
};

type Filters = {
    search?: string | null;
    doctor_id?: string | number | null;
    from?: string | null;
    to?: string | null;
};

type Props = {
    hospital: HospitalOption | null;
    hospitals: HospitalOption[];
    filters: Filters;
    doctors: { id: number; name: string }[];
    prescriptions: Paginated<Row> | null;
};

export default function HospitalPrescriptions({
    hospital,
    hospitals,
    filters,
    doctors,
    prescriptions,
}: Props) {
    const { t, date } = useText();
    const [values, setValues] = useState({
        search: filters.search ?? "",
        doctor_id: String(filters.doctor_id ?? ""),
        from: filters.from ?? "",
        to: filters.to ?? "",
    });
    const url = route("hospital.prescriptions.index");
    const query: Record<string, number> =
        hospitals.length > 0 && hospital ? { hospital_id: hospital.id } : {};
    const change = (name: keyof typeof values, value: string) =>
        setValues({ ...values, [name]: value });

    return (
        <AppLayout>
            <Head
                title={t("Hospital prescriptions", "হাসপাতালের প্রেসক্রিপশন")}
            />
            <section className="mx-auto w-full max-w-[1400px] space-y-5 p-4 sm:p-6">
                <HospitalPageHeader
                    title={t(
                        "Hospital prescriptions",
                        "হাসপাতালের প্রেসক্রিপশন",
                    )}
                    hospital={hospital}
                    hospitals={hospitals}
                    url={url}
                />
                {prescriptions && (
                    <Panel bodyClassName="p-0 sm:p-0">
                        <form
                            className="grid items-end gap-3 border-b border-border p-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-[2fr_1.5fr_1fr_1fr_auto]"
                            onSubmit={(event) => {
                                event.preventDefault();
                                router.get(
                                    url,
                                    {
                                        ...query,
                                        ...Object.fromEntries(
                                            Object.entries(values).filter(
                                                ([, value]) => value,
                                            ),
                                        ),
                                    },
                                    { preserveState: true },
                                );
                            }}
                        >
                            <Field
                                label={t("Patient or number", "রোগী বা নম্বর")}
                            >
                                <input
                                    type="search"
                                    className={fieldClass}
                                    placeholder={t(
                                        "Name, mobile or prescription number",
                                        "নাম, মোবাইল বা প্রেসক্রিপশন নম্বর",
                                    )}
                                    value={values.search}
                                    onChange={(event) =>
                                        change("search", event.target.value)
                                    }
                                />
                            </Field>
                            <Field label={t("Doctor", "ডাক্তার")}>
                                <select
                                    className={fieldClass}
                                    value={values.doctor_id}
                                    onChange={(event) =>
                                        change("doctor_id", event.target.value)
                                    }
                                >
                                    <option value="">
                                        {t("All doctors", "সব ডাক্তার")}
                                    </option>
                                    {doctors.map((doctor) => (
                                        <option
                                            key={doctor.id}
                                            value={doctor.id}
                                        >
                                            {doctor.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label={t("From", "শুরু")}>
                                <input
                                    type="date"
                                    className={fieldClass}
                                    value={values.from}
                                    onChange={(event) =>
                                        change("from", event.target.value)
                                    }
                                />
                            </Field>
                            <Field label={t("To", "শেষ")}>
                                <input
                                    type="date"
                                    className={fieldClass}
                                    min={values.from}
                                    value={values.to}
                                    onChange={(event) =>
                                        change("to", event.target.value)
                                    }
                                />
                            </Field>
                            <Button type="submit" variant="outline">
                                <Search />
                                {t("Search", "খুঁজুন")}
                            </Button>
                        </form>
                        {prescriptions.data.length === 0 ? (
                            <p className="px-5 py-10 text-center text-sm text-muted-foreground">
                                {t(
                                    "No prescriptions found.",
                                    "কোনো প্রেসক্রিপশন পাওয়া যায়নি।",
                                )}
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {prescriptions.data.map((row) => (
                                    <li
                                        key={row.uuid}
                                        className="flex flex-col gap-3 p-4 sm:px-5 md:flex-row md:items-start"
                                    >
                                        <div className="min-w-0 flex-1 text-sm text-muted-foreground">
                                            <p className="font-semibold text-foreground">
                                                {row.patient.name}
                                            </p>
                                            <p>
                                                {[
                                                    row.date && date(row.date),
                                                    row.doctor,
                                                    row.number,
                                                    row.diagnosis,
                                                ]
                                                    .filter(Boolean)
                                                    .join(" · ")}
                                            </p>
                                            <MedicineList
                                                medicines={row.medicines}
                                            />
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <a
                                                    href={route(
                                                        "hospital.records.prescriptions.show",
                                                        {
                                                            patient:
                                                                row.patient
                                                                    .uuid,
                                                            prescription:
                                                                row.uuid,
                                                            ...query,
                                                        },
                                                    )}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <Eye />
                                                    {t("View", "দেখুন")}
                                                </a>
                                            </Button>
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={route(
                                                        "hospital.records.show",
                                                        {
                                                            patient:
                                                                row.patient
                                                                    .uuid,
                                                            ...query,
                                                        },
                                                    )}
                                                >
                                                    <FolderOpen />
                                                    {t(
                                                        "Patient file",
                                                        "রোগীর ফাইল",
                                                    )}
                                                </Link>
                                            </Button>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <div className="px-4 pb-4">
                            <Pagination items={prescriptions} />
                        </div>
                    </Panel>
                )}
            </section>
        </AppLayout>
    );
}
