import FlashBanner from "@/Components/hospital/FlashBanner";
import PharmacyOrderCell from "@/Components/patient/pharmacy-order";
import PageHeader from "@/Components/PageHeader";
import { Pagination } from "@/Components/pagination";
import Table from "@/Components/Table";
import AppLayout from "@/Layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { Head, router, useForm, usePage } from "@inertiajs/react";
import { Printer } from "lucide-react";
import PrescriptionQrCode from "@/Components/prescription-qr-code";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: "Prescriptions",
        href: "/prescriptions",
    },
];

export default function PatientIndex(props) {
    const { t } = useText();
    const word = useWord();
    const { filters } = usePage().props;

    const { data, setData } = useForm({
        search: filters?.search || "",
    });
    const handleSearch = (e) => {
        setData("search", e.target.value);
        router.get(
            route("prescriptions.index"),
            { ...filters, search: e.target.value },
            { preserveState: true },
        );
    };

    const handleReset = () => {
        setData("search", "");
        router.get(
            route("prescriptions.index"),
            {},
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    const handlePerPageChange = (e) => {
        router.get(
            route("prescriptions.index"),
            { ...filters, perPage: e.target.value },
            { preserveState: true },
        );
    };

    const columns = [
        {
            key: "prescription_number",
            label: t("Prescription No", "প্রেসক্রিপশন নম্বর"),
            render: (item) => item.prescription_number,
        },
        {
            key: "doctor",
            label: t("Doctor", "ডাক্তার"),
            render: (item) => (
                <div>
                    {item.doctor?.name || "—"}
                    <div>
                        <strong>{t("Mobile:", "মোবাইল:")} </strong>
                        {item.doctor?.doctor?.phone || "—"}
                    </div>
                    <div>
                        <strong>{t("Designation:", "পদবি:")} </strong>
                        {item.doctor?.doctor?.designation || "—"}
                    </div>
                    <div>
                        <strong>{t("Specialization:", "বিশেষজ্ঞতা:")} </strong>
                        {item.doctor?.doctor?.specialization || "—"}
                    </div>
                </div>
            ),
        },
        {
            key: "date",
            label: t("Date", "তারিখ"),
            render: (item) => item.created_at || "—",
        },
        {
            key: "status",
            label: t("Status", "অবস্থা"),
            className: "text-center",
            render: (item) => (
                <span
                    className={`badge ${item.status ? "badge--success" : "badge--warning"}`}
                >
                    {word(item.status)}
                </span>
            ),
        },
        {
            key: "pharmacy",
            label: t("Pharmacy", "ফার্মেসি"),
            render: (item) => (
                <PharmacyOrderCell
                    prescription={item.uuid}
                    issued={item.status === "issued"}
                    order={item.latest_pharmacy_order}
                />
            ),
        },
    ];

    const PrintPrescription = ({ prescription }) => {
        return (
            <>
                <a
                    target="_blank"
                    href={route("eprescription.pdf", prescription.uuid)}
                    className="rounded-lg bg-[var(--btn-base-color)] p-3 text-white hover:bg-[var(--btn-base-hover-color)] hover:underline"
                >
                    <Printer size={20} />
                </a>
                <PrescriptionQrCode
                    prescriptionId={prescription.uuid}
                    prescriptionNumber={prescription.prescription_number}
                    canGenerate={prescription.status === "issued"}
                />
            </>
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Prescriptions", "প্রেসক্রিপশন")} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <FlashBanner errorKeys={["pharmacy_id"]} />
                <PageHeader
                    data={data}
                    perPageItem={filters.per_page}
                    handlePerPageChange={handlePerPageChange}
                    handleSearch={handleSearch}
                    placeholder={t(
                        "Search By Patient ...",
                        "রোগী দিয়ে খুঁজুন…",
                    )}
                    handleReset={handleReset}
                    handleCreate={null}
                    canCreate={null}
                />

                <div className="relative overflow-x-auto shadow-md sm:rounded-lg">
                    <div className="inline-block min-w-full">
                        <Table
                            items={props.prescriptions?.data}
                            columns={columns}
                            actionHeadClass="border p-4 w-24 text-center"
                            renderActions={(prescription) => (
                                <PrintPrescription
                                    prescription={prescription}
                                />
                            )}
                            emptyMessage="No Prescriptions found."
                        />
                        <div className="mt-4">
                            <Pagination items={props.prescriptions} />
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
