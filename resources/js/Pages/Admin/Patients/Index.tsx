import { ConfirmDialog } from "@/Components/ConfirmDialog";
import FilterSelect from "@/Components/filter-select";
import PageHeader from "@/Components/PageHeader";
import { Pagination } from "@/Components/pagination";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useCan } from "@/lib/can";
import { type BreadcrumbItem } from "@/types";
import { Head, router, useForm, usePage } from "@inertiajs/react";
import dayjs from "dayjs";
import { Edit, Trash2 } from "lucide-react";
import React, { useEffect, useState } from "react";
import { ToastContainer, toast } from "react-toastify";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Patients", href: "/patients" },
];

export default function Index(props) {
    const { t } = useText();
    const word = useWord();
    const { flash, filters } = usePage().props;
    const [expanded, setExpanded] = useState({});
    const [showConfirm, setShowConfirm] = useState(false);
    const [patientId, setPatientId] = useState(false);
    const canCreate = useCan("Create") && props.canAdd;
    const canEdit = useCan("Edit");
    const canDelete = useCan("Delete");

    const toggleExpand = (id) => {
        setExpanded({});
        setExpanded((prev) => ({ ...prev, [id]: !prev[id] }));
    };

    const { data, setData } = useForm({
        search: filters?.search || "",
    });

    const handleReset = () => {
        setData("search", "");
        router.get(
            route("patients.index"),
            {},
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    const handleConfirm = () => {
        router.delete(route("patients.destroy", patientId), {
            preserveScroll: true,
            onSuccess: () => {
                setShowConfirm(false);
            },
        });
    };

    const handleCancel = () => {
        setShowConfirm(false);
    };

    // if Laravel flashed an ID, open PDF
    useEffect(() => {
        if (flash.prescription_id) {
            window.open(
                route("eprescription.pdf", flash.prescription_id),
                "_blank",
            );
            return () => (flash.prescription_id = null);
        }
    }, [flash.prescription_id]);

    const handleSearch = (e) => {
        setData("search", e.target.value);
        router.get(
            route("patients.index"),
            { ...filters, search: e.target.value },
            { preserveState: true },
        );
    };

    const handleFilter = (change) => {
        router.get(
            route("patients.index"),
            { ...filters, ...change },
            { preserveState: true },
        );
    };

    const handlePerPageChange = (e) => {
        router.get(
            route("patients.index"),
            { ...filters, per_page: e.target.value },
            { preserveState: true },
        );
    };

    const handleSort = (field) => {
        const isSameField = filters.sort_by === field;
        const direction =
            isSameField && filters.sort_direction === "asc" ? "desc" : "asc";
        router.get(
            route("patients.index"),
            {
                ...filters,
                sort_by: field,
                sort_direction: direction,
            },
            { preserveState: true },
        );
    };

    const renderSortIcon = (field) => {
        if (filters.sort_by !== field) return "⇅";
        return filters.sort_direction === "asc" ? "↑" : "↓";
    };

    useEffect(() => {
        if (flash.message.success) {
            toast.success(flash.message.success);
        }
        if (flash.message.error) {
            toast.error(flash.message.error);
        }
    }, [flash]);

    useEffect(() => {
        if (props.patients.data.length > 0) {
            toggleExpand(props.patients.data[0].id);
        }
    }, []);

    const handleCreate = () => {
        router.visit(route("patients.create"));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("All Patients", "সব রোগী")} />
            <ToastContainer />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {/* Header */}
                <PageHeader
                    data={data}
                    perPageItem={filters.per_page}
                    handlePerPageChange={handlePerPageChange}
                    handleSearch={handleSearch}
                    placeholder={t(
                        "Mobile, name or patient ID",
                        "মোবাইল, নাম বা রোগীর আইডি",
                    )}
                    handleReset={handleReset}
                    handleCreate={handleCreate}
                    canCreate={canCreate}
                />
                <div className="flex flex-wrap gap-4">
                    <FilterSelect
                        label={t("Gender", "লিঙ্গ")}
                        value={filters.gender ?? ""}
                        onChange={(gender) => handleFilter({ gender })}
                        options={[
                            { value: "", label: t("All", "সব") },
                            { value: "male", label: t("Male", "পুরুষ") },
                            { value: "female", label: t("Female", "মহিলা") },
                            { value: "other", label: t("Other", "অন্যান্য") },
                        ]}
                    />
                    <FilterSelect
                        label={t("Blood group", "রক্তের গ্রুপ")}
                        value={filters.blood_group ?? ""}
                        onChange={(blood_group) =>
                            handleFilter({ blood_group })
                        }
                        options={[
                            { value: "", label: t("All", "সব") },
                            ...[
                                "A+",
                                "A-",
                                "B+",
                                "B-",
                                "AB+",
                                "AB-",
                                "O+",
                                "O-",
                            ].map((group) => ({ value: group, label: group })),
                        ]}
                    />
                </div>
                {!props.canAdd && !filters.search && (
                    <p className="text-muted-foreground text-sm">
                        {t(
                            "These are your own patients. To find anyone else, search by mobile number, full patient ID or name.",
                            "এখানে শুধু আপনার নিজের রোগীরা আছেন। অন্য কাউকে খুঁজতে মোবাইল নম্বর, পুরো রোগী আইডি বা নাম লিখুন।",
                        )}
                    </p>
                )}
                <div className="relative overflow-x-auto shadow-md sm:rounded-lg">
                    <div className="inline-block min-w-full">
                        <table className="w-full border text-left text-sm text-gray-500 rtl:text-right dark:text-gray-400">
                            <thead className="border-b border-border bg-muted text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    {[
                                        "patient_number",
                                        "name",
                                        "phone",
                                        "gender",
                                        "address",
                                        "city",
                                        "created_at",
                                    ].map((field) => (
                                        <th
                                            key={field}
                                            onClick={() => handleSort(field)}
                                            className="cursor-pointer px-4 py-3 hover:text-foreground"
                                        >
                                            <div className="flex items-center space-x-1">
                                                <span className="capitalize">
                                                    {word(
                                                        field.replace("_", " "),
                                                    )}
                                                </span>
                                                <span>
                                                    {renderSortIcon(field)}
                                                </span>
                                            </div>
                                        </th>
                                    ))}

                                    <th className="px-4 py-3 text-center">
                                        {t("Actions", "কাজ")}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.patients?.data?.length > 0 ? (
                                    props.patients.data.map((patient) => (
                                        <React.Fragment key={patient.id}>
                                            <tr className="border border-gray-200 bg-white hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:hover:bg-gray-600">
                                                <td className="border p-4">
                                                    {patient.patient_number}
                                                </td>
                                                <td className="border p-4">
                                                    <button
                                                        onClick={() =>
                                                            toggleExpand(
                                                                patient.id,
                                                            )
                                                        }
                                                        className="font-medium text-primary underline-offset-2 hover:underline"
                                                    >
                                                        {patient.name}
                                                    </button>
                                                </td>
                                                <td className="border p-4">
                                                    {patient.phone}
                                                </td>
                                                <td className="border p-4">
                                                    {word(patient.gender)}
                                                </td>
                                                <td className="border p-4">
                                                    {patient.address}
                                                </td>
                                                <td className="border p-4">
                                                    {patient.city}
                                                </td>
                                                <td className="border p-4">
                                                    {patient.created_at}
                                                </td>
                                                <td className="border p-4 text-center align-middle">
                                                    <div className="flex items-center justify-center gap-2">
                                                        <Button
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.get(
                                                                    route(
                                                                        "patients.show",
                                                                        patient.id,
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                "Record",
                                                                "রেকর্ড",
                                                            )}
                                                        </Button>
                                                        {canEdit &&
                                                            patient.can_edit && (
                                                                <Button
                                                                    onClick={() =>
                                                                        router.get(
                                                                            route(
                                                                                "patients.edit",
                                                                                patient.id,
                                                                            ),
                                                                        )
                                                                    }
                                                                    className="inline-flex cursor-pointer items-center text-white"
                                                                >
                                                                    <Edit className="mr-1 h-4 w-4" />{" "}
                                                                    {t(
                                                                        "Edit",
                                                                        "সম্পাদনা",
                                                                    )}
                                                                </Button>
                                                            )}
                                                        {canDelete &&
                                                            patient.can_delete && (
                                                                <Button
                                                                    variant="destructive"
                                                                    className="cursor-pointer text-white md:ml-2"
                                                                    onClick={() => {
                                                                        setShowConfirm(
                                                                            true,
                                                                        );
                                                                        setPatientId(
                                                                            patient.id,
                                                                        );
                                                                    }}
                                                                >
                                                                    <Trash2 className="mr-1 h-4 w-4" />{" "}
                                                                    {t(
                                                                        "Delete",
                                                                        "মুছুন",
                                                                    )}
                                                                </Button>
                                                            )}
                                                    </div>
                                                </td>
                                            </tr>
                                            {expanded[patient.id] && (
                                                <tr>
                                                    <td
                                                        colSpan="6"
                                                        className="border bg-gray-50 p-4"
                                                    >
                                                        <div className="grid grid-cols-2 gap-4">
                                                            <div>
                                                                <h2 className="mb-2 font-bold">
                                                                    {t(
                                                                        "Prescriptions",
                                                                        "প্রেসক্রিপশন",
                                                                    )}
                                                                </h2>
                                                                {patient
                                                                    ?.prescriptions
                                                                    ?.length >
                                                                0 ? (
                                                                    <ul className="ml-5 list-disc">
                                                                        {patient.prescriptions.map(
                                                                            (
                                                                                p,
                                                                            ) => (
                                                                                <li
                                                                                    className="mt-5"
                                                                                    key={
                                                                                        p.id
                                                                                    }
                                                                                >
                                                                                    <a
                                                                                        href={route(
                                                                                            "eprescription.pdf",
                                                                                            p.uuid,
                                                                                        )}
                                                                                        className="rounded-lg bg-[var(--btn-base-color)] px-2 py-2 text-white hover:bg-[var(--btn-base-hover-color)]"
                                                                                        target="_blank"
                                                                                    >
                                                                                        {dayjs(
                                                                                            p.created_at,
                                                                                            [
                                                                                                "YYYY-MM-DD",
                                                                                                "HH:mm:ss",
                                                                                            ],
                                                                                        ).format(
                                                                                            "YYYY-MM-DD HH:mm:ss",
                                                                                        )}{" "}
                                                                                        -{" "}
                                                                                        {p.diagnosis ||
                                                                                            t(
                                                                                                "No diagnosis",
                                                                                                "রোগ নির্ণয় নেই",
                                                                                            )}
                                                                                    </a>
                                                                                </li>
                                                                            ),
                                                                        )}
                                                                    </ul>
                                                                ) : (
                                                                    <p className="text-gray-500">
                                                                        {t(
                                                                            "No prescriptions",
                                                                            "প্রেসক্রিপশন নেই",
                                                                        )}
                                                                    </p>
                                                                )}
                                                            </div>

                                                            <div>
                                                                <h2 className="mb-2 font-bold">
                                                                    {t(
                                                                        "Vitals",
                                                                        "শারীরিক মাপ",
                                                                    )}
                                                                </h2>
                                                                {patient?.vitals
                                                                    .length >
                                                                0 ? (
                                                                    <ul className="ml-5 list-disc">
                                                                        {patient.vitals.map(
                                                                            (
                                                                                v,
                                                                            ) => (
                                                                                <div
                                                                                    className="mb-1 border-b"
                                                                                    key={
                                                                                        v.id
                                                                                    }
                                                                                >
                                                                                    {v.blood_pressure && (
                                                                                        <li>
                                                                                            {t(
                                                                                                "BP:",
                                                                                                "রক্তচাপ:",
                                                                                            )}{" "}
                                                                                            {v.blood_pressure ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                    {v.heart_rate && (
                                                                                        <li>
                                                                                            {t(
                                                                                                "HR:",
                                                                                                "হৃদস্পন্দন:",
                                                                                            )}{" "}
                                                                                            {v.heart_rate ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                    {v.temperature && (
                                                                                        <li>
                                                                                            {t(
                                                                                                "Temp:",
                                                                                                "তাপমাত্রা:",
                                                                                            )}{" "}
                                                                                            {v.temperature ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                    {v.oxygen_saturation && (
                                                                                        <li>
                                                                                            SpO₂:{" "}
                                                                                            {v.oxygen_saturation ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                    {v.respiratory_rate && (
                                                                                        <li>
                                                                                            {t(
                                                                                                "RR:",
                                                                                                "শ্বাসের হার:",
                                                                                            )}{" "}
                                                                                            {v.respiratory_rate ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                    {v.weight && (
                                                                                        <li>
                                                                                            {t(
                                                                                                "Wt:",
                                                                                                "ওজন:",
                                                                                            )}{" "}
                                                                                            {v.weight ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                    {v.height && (
                                                                                        <li>
                                                                                            {t(
                                                                                                "Ht:",
                                                                                                "উচ্চতা:",
                                                                                            )}{" "}
                                                                                            {v.height ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                    {v.bmi && (
                                                                                        <li>
                                                                                            BMI:{" "}
                                                                                            {v.bmi ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                    {v.notes && (
                                                                                        <li>
                                                                                            {t(
                                                                                                "Notes:",
                                                                                                "নোট:",
                                                                                            )}{" "}
                                                                                            {v.notes ||
                                                                                                " "}
                                                                                        </li>
                                                                                    )}
                                                                                </div>
                                                                            ),
                                                                        )}
                                                                    </ul>
                                                                ) : (
                                                                    <p className="text-gray-500">
                                                                        {t(
                                                                            "No vitals recorded",
                                                                            "কোনো মাপ লেখা নেই",
                                                                        )}
                                                                    </p>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td
                                                        colSpan="2"
                                                        className="border bg-gray-50 p-4"
                                                    >
                                                        <Button
                                                            className="cursor-pointer rounded-lg !p-3 text-white md:ml-2"
                                                            onClick={() => {
                                                                router.visit(
                                                                    route(
                                                                        "patients.show",
                                                                        patient.id,
                                                                    ),
                                                                );
                                                            }}
                                                        >
                                                            {t(
                                                                "View Details",
                                                                "বিস্তারিত দেখুন",
                                                            )}
                                                        </Button>
                                                    </td>
                                                </tr>
                                            )}
                                        </React.Fragment>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            className="p-4 text-center"
                                            colSpan="8"
                                        >
                                            {t(
                                                "No Patients found.",
                                                "কোনো রোগী পাওয়া যায়নি।",
                                            )}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                        <div className="mt-4">
                            <Pagination items={props.patients} />
                        </div>
                    </div>
                </div>
            </div>
            <ConfirmDialog
                title={t("Delete Patient", "রোগী মুছুন")}
                message={t(
                    "Are you sure you want to delete this Patient?",
                    "এই রোগীর তথ্য মুছতে চান?",
                )}
                onConfirm={handleConfirm}
                onCancel={handleCancel}
                isOpen={showConfirm}
            />
        </AppLayout>
    );
}
