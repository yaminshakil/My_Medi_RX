import Panel from "@/Components/dashboard/Panel";
import { Pagination } from "@/Components/pagination";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import AppLayout from "@/Layouts/app-layout";
import { Head, Link, router } from "@inertiajs/react";
import { FileText, ClipboardList, Search } from "lucide-react";
import { type FormEvent, useState } from "react";

type PatientRow = {
    uuid: string;
    name: string;
    patient_number: string;
    phone: string | null;
    gender: string | null;
    age: number | null;
    blood_group: string | null;
    documents_count: number;
    summaries_count: number;
};

type Paginated<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

type Props = {
    hospital: { id: number; hospital_name: string } | null;
    hospitals: { id: number; hospital_name: string }[];
    filters: { search: string };
    patients: Paginated<PatientRow> | null;
};

export default function PatientRecordsIndex({
    hospital,
    hospitals,
    filters,
    patients,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const isAdmin = hospitals.length > 0;

    const visit = (params: Record<string, string | number>) =>
        router.get(route("hospital.records.index"), params, {
            preserveState: true,
            replace: true,
        });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        visit({
            ...(isAdmin && hospital ? { hospital_id: hospital.id } : {}),
            ...(search.trim() ? { search: search.trim() } : {}),
        });
    };

    const recordUrl = (patient: PatientRow) =>
        route("hospital.records.show", {
            patient: patient.uuid,
            ...(isAdmin && hospital ? { hospital_id: hospital.id } : {}),
            ...(filters.search ? { lookup: filters.search } : {}),
        });

    return (
        <AppLayout>
            <Head title="Patient Records" />

            <section className="mx-auto w-full max-w-[1400px] space-y-5 p-4 sm:p-6">
                <header className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold text-foreground">
                            Patient Records
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Lab reports, documents, discharge summaries and
                            prescriptions
                            {hospital ? ` at ${hospital.hospital_name}` : ""}.
                        </p>
                    </div>
                    {isAdmin && (
                        <select
                            aria-label="Hospital"
                            value={hospital?.id ?? ""}
                            onChange={(event) =>
                                visit({ hospital_id: event.target.value })
                            }
                            className="h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs"
                        >
                            {hospitals.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.hospital_name}
                                </option>
                            ))}
                        </select>
                    )}
                </header>

                {!patients ? (
                    <Panel>
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            There is no hospital to keep records for yet.
                            Register a hospital first.
                        </p>
                    </Panel>
                ) : (
                    <Panel bodyClassName="space-y-4">
                        <form
                            onSubmit={submit}
                            className="flex flex-col gap-2 sm:flex-row"
                        >
                            <div className="relative flex-1">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Search by name, phone or patient number"
                                    aria-label="Search patients"
                                    className="pl-9"
                                />
                            </div>
                            <Button
                                type="submit"
                                className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                            >
                                Search
                            </Button>
                        </form>
                        <p className="text-xs text-muted-foreground">
                            The list shows patients who have visited this
                            hospital. To find someone new, search by their exact
                            phone number or patient number.
                        </p>

                        {patients.data.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                {filters.search
                                    ? "No patient matches that search."
                                    : "No patients have visited this hospital yet."}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[720px] text-sm">
                                    <thead>
                                        <tr className="border-b border-border text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            <th className="py-2 pr-3">
                                                Patient
                                            </th>
                                            <th className="py-2 pr-3">Phone</th>
                                            <th className="py-2 pr-3">
                                                Age / sex
                                            </th>
                                            <th className="py-2 pr-3">Blood</th>
                                            <th className="py-2 pr-3 text-right">
                                                Records
                                            </th>
                                            <th className="py-2" />
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {patients.data.map((patient) => (
                                            <tr key={patient.uuid}>
                                                <td className="py-3 pr-3">
                                                    <p className="font-medium text-foreground">
                                                        {patient.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {patient.patient_number}
                                                    </p>
                                                </td>
                                                <td className="py-3 pr-3 text-foreground">
                                                    {patient.phone ?? "—"}
                                                </td>
                                                <td className="py-3 pr-3 text-foreground">
                                                    {[
                                                        patient.age !== null
                                                            ? `${patient.age} y`
                                                            : null,
                                                        patient.gender,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(" / ") || "—"}
                                                </td>
                                                <td className="py-3 pr-3 text-foreground">
                                                    {patient.blood_group ?? "—"}
                                                </td>
                                                <td className="py-3 pr-3 text-right whitespace-nowrap text-muted-foreground">
                                                    <span
                                                        className="mr-3 inline-flex items-center gap-1"
                                                        title="Documents"
                                                    >
                                                        <FileText className="size-4" />
                                                        {
                                                            patient.documents_count
                                                        }
                                                    </span>
                                                    <span
                                                        className="inline-flex items-center gap-1"
                                                        title="Discharge summaries"
                                                    >
                                                        <ClipboardList className="size-4" />
                                                        {
                                                            patient.summaries_count
                                                        }
                                                    </span>
                                                </td>
                                                <td className="py-3 text-right">
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={recordUrl(
                                                                patient,
                                                            )}
                                                        >
                                                            Open record
                                                        </Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        <Pagination items={patients} />
                    </Panel>
                )}
            </section>
        </AppLayout>
    );
}
