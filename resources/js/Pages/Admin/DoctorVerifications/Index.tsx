import {
    AdminPage,
    DataTable,
    Figure,
    StatusTag,
    useFilters,
} from "@/Components/admin/ui";
import { Pagination } from "@/Components/pagination";
import { Empty, Field, Panel, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { Link } from "@inertiajs/react";
import { BadgeCheck } from "lucide-react";

type Props = {
    doctors: {
        data: {
            id: number;
            name: string;
            email: string;
            registration_no: string | null;
            specialization: string | null;
            status: string;
            documents: number;
            created_at: string | null;
        }[];
    };
    filters: { status: string; search: string | null };
    waiting: { doctors: number; hospitals: number; pharmacies: number };
    canVerifyFacilities: boolean;
};

export default function Index({
    doctors,
    filters,
    waiting,
    canVerifyFacilities,
}: Props) {
    const { t, number, date } = useText();
    const url = route("admin.doctor-verifications.index");
    const { values, set } = useFilters(url, {
        status: filters.status,
        search: filters.search ?? "",
    });

    return (
        <AdminPage
            icon={BadgeCheck}
            title={t("Account approval", "অ্যাকাউন্ট অনুমোদন")}
            intro={t(
                "Check the BMDC number and documents of each doctor. A doctor cannot see patients or write prescriptions before approval.",
                "প্রতিটি ডাক্তারের BMDC নম্বর ও কাগজপত্র যাচাই করুন। অনুমোদনের আগে ডাক্তার রোগী দেখতে বা প্রেসক্রিপশন লিখতে পারেন না।",
            )}
            href={url}
        >
            <div className="grid gap-4 sm:grid-cols-3">
                <Figure
                    label={t("Doctors waiting", "অপেক্ষায় থাকা ডাক্তার")}
                    value={number(waiting.doctors)}
                />
                <Figure
                    label={t("Hospitals waiting", "অপেক্ষায় থাকা হাসপাতাল")}
                    value={number(waiting.hospitals)}
                    note={
                        canVerifyFacilities && (
                            <Link
                                className="text-primary underline"
                                href={route("hospital.index")}
                            >
                                {t("Open hospitals", "হাসপাতাল খুলুন")}
                            </Link>
                        )
                    }
                />
                <Figure
                    label={t("Pharmacies waiting", "অপেক্ষায় থাকা ফার্মেসি")}
                    value={number(waiting.pharmacies)}
                    note={
                        canVerifyFacilities && (
                            <Link
                                className="text-primary underline"
                                href={route("admin.pharmacies.index")}
                            >
                                {t("Open pharmacies", "ফার্মেসি খুলুন")}
                            </Link>
                        )
                    }
                />
            </div>
            <Panel title={t("Doctors", "ডাক্তার")}>
                <div className="mb-4 grid gap-4 sm:grid-cols-2">
                    <Field label={t("Search", "খুঁজুন")}>
                        <input
                            type="search"
                            className={fieldClass}
                            value={values.search}
                            onChange={(event) =>
                                set("search", event.target.value, 400)
                            }
                            placeholder={t(
                                "Name, email or BMDC number",
                                "নাম, ইমেইল বা BMDC নম্বর",
                            )}
                        />
                    </Field>
                    <Field label={t("Status", "অবস্থা")}>
                        <select
                            className={fieldClass}
                            value={values.status}
                            onChange={(event) =>
                                set("status", event.target.value)
                            }
                        >
                            <option value="pending">
                                {t("Waiting", "অপেক্ষায়")}
                            </option>
                            <option value="approved">
                                {t("Approved", "অনুমোদিত")}
                            </option>
                            <option value="rejected">
                                {t("Rejected", "বাতিল")}
                            </option>
                            <option value="all">{t("All", "সব")}</option>
                        </select>
                    </Field>
                </div>
                {doctors.data.length === 0 ? (
                    <Empty>
                        {t(
                            "No doctor in this list.",
                            "এই তালিকায় কোনো ডাক্তার নেই।",
                        )}
                    </Empty>
                ) : (
                    <DataTable
                        heads={[
                            t("Doctor", "ডাক্তার"),
                            t("BMDC number", "BMDC নম্বর"),
                            t("Specialization", "বিশেষত্ব"),
                            t("Documents", "কাগজপত্র"),
                            t("Joined", "যোগদান"),
                            t("Status", "অবস্থা"),
                            "",
                        ]}
                    >
                        {doctors.data.map((doctor) => (
                            <tr key={doctor.id}>
                                <td>
                                    <p className="font-medium">{doctor.name}</p>
                                    <p className="text-xs whitespace-nowrap text-muted-foreground">
                                        {doctor.email}
                                    </p>
                                </td>
                                <td className="whitespace-nowrap">
                                    {doctor.registration_no || "—"}
                                </td>
                                <td>{doctor.specialization || "—"}</td>
                                <td>{number(doctor.documents)}</td>
                                <td className="whitespace-nowrap">
                                    {doctor.created_at
                                        ? date(doctor.created_at)
                                        : "—"}
                                </td>
                                <td>
                                    <StatusTag status={doctor.status} />
                                </td>
                                <td>
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            href={route(
                                                "admin.doctor-verifications.show",
                                                doctor.id,
                                            )}
                                        >
                                            {t("Check", "যাচাই")}
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </DataTable>
                )}
                <Pagination items={doctors} />
            </Panel>
        </AdminPage>
    );
}
