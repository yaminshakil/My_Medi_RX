import { StatusTag } from "@/Components/admin/ui";
import { ConfirmDialog } from "@/Components/ConfirmDialog";
import FilterSelect from "@/Components/filter-select";
import PageHeader from "@/Components/PageHeader";
import { Pagination } from "@/Components/pagination";
import Table from "@/Components/Table";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { useCan } from "@/lib/can";
import { type BreadcrumbItem } from "@/types";
import { Head, router, useForm, usePage } from "@inertiajs/react";
import { FormEventHandler, useEffect, useState } from "react";
import { ToastContainer, toast } from "react-toastify";
import MoreDropdown from "./MoreDropdown";

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: "Doctors",
        href: "/doctors",
    },
];

export default function Index({ doctors, canManage, specialties = [] }) {
    const { t, number } = useText();
    const { flash, filters } = usePage().props;
    const [showConfirm, setShowConfirm] = useState(false);
    const [doctor, setDoctor] = useState(false);
    const canCreate = useCan("Create") && canManage;
    const canEdit = useCan("Edit") && canManage;
    const canDelete = useCan("Delete") && canManage;

    const { data, setData } = useForm({
        search: filters?.search || "",
    });

    const handleFilter = (change) => {
        router.get(
            route("doctors.index"),
            { ...filters, ...change },
            { preserveState: true, preserveScroll: true },
        );
    };

    const handleSearch = (e: React.ChangeEvent<HTMLInputElement>) => {
        const value = e.target.value;
        setData("search", value);
        handleFilter({ search: value });
    };

    const handleReset = () => {
        setData("search", "");
        router.get(
            route("doctors.index"),
            {},
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    useEffect(() => {
        if (flash.message.success) {
            toast.success(flash.message.success);
        }
        if (flash.message.error) {
            toast.error(flash.message.error);
        }
    }, [flash]);

    const handleConfirm = () => {
        router.delete(route("doctors.destroy", doctor.doctor), {
            preserveScroll: true,
        });
        setShowConfirm(false);
    };

    const handleCancel = () => {
        setShowConfirm(false);
    };

    const handlePerPageChange = (e) => {
        router.get(
            route("doctors.index"),
            { ...filters, per_page: e.target.value },
            { preserveState: true },
        );
    };

    const handleEdit: FormEventHandler = (item) => {
        router.get(route("doctors.edit", { doctor: item.doctor.uuid }));
    };

    const handleDelete: FormEventHandler = (item) => {
        setDoctor(item);
        setShowConfirm(true);
    };

    const columns = [
        { key: "#", label: "#", render: (item) => item.id },
        { key: "name", label: "Name" },
        { key: "email", label: "Email" },
        { key: "registration_no", label: t("BMDC number", "BMDC নম্বর") },
        { key: "specialization", label: t("Specialization", "বিশেষত্ব") },
        { key: "qualification", label: t("Degrees", "ডিগ্রি") },
        {
            key: "chambers",
            label: t("Chambers", "চেম্বার"),
            render: (item) => number(item.chambers ?? 0),
        },
        {
            key: "verification_status",
            label: t("Approval", "অনুমোদন"),
            render: (item) =>
                item.verification_status ? (
                    <StatusTag status={item.verification_status} />
                ) : (
                    "—"
                ),
        },
        {
            key: "featured",
            label: "Featured",
            className: "text-center",
            render: (item) => (
                <span
                    className={`badge ${item.featured ? "badge--success" : "badge--warning"}`}
                >
                    {item.featured ? "Featured" : "Non Featured"}
                </span>
            ),
        },
        {
            key: "active",
            label: "Status",
            className: "text-center",
            render: (item) => (
                <span
                    className={`badge ${item.active ? "badge--success" : "badge--warning"}`}
                >
                    {item.active ? "Active" : "Inactive"}
                </span>
            ),
        },
        { key: "created_at", label: "Created At" },
    ];

    const handleCreate = () => {
        router.visit(route("doctors.create"));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Doctors" />
            <ToastContainer />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <PageHeader
                    data={data}
                    perPageItem={filters.per_page}
                    handlePerPageChange={handlePerPageChange}
                    handleSearch={handleSearch}
                    placeholder="Search doctor ..."
                    handleReset={handleReset}
                    handleCreate={handleCreate}
                    canCreate={canCreate}
                />
                <div className="flex flex-wrap gap-4">
                    <FilterSelect
                        label={t("Approval", "অনুমোদন")}
                        value={filters.approval ?? ""}
                        onChange={(approval) => handleFilter({ approval })}
                        options={[
                            { value: "", label: t("All", "সব") },
                            {
                                value: "pending",
                                label: t("Pending", "অপেক্ষায়"),
                            },
                            {
                                value: "approved",
                                label: t("Approved", "অনুমোদিত"),
                            },
                            {
                                value: "rejected",
                                label: t("Rejected", "বাতিল"),
                            },
                        ]}
                    />
                    <FilterSelect
                        label={t("Status", "অবস্থা")}
                        value={filters.active ?? ""}
                        onChange={(active) => handleFilter({ active })}
                        options={[
                            { value: "", label: t("All", "সব") },
                            { value: "1", label: t("Active", "সক্রিয়") },
                            { value: "0", label: t("Inactive", "নিষ্ক্রিয়") },
                        ]}
                    />
                    <FilterSelect
                        label={t("Specialization", "বিশেষত্ব")}
                        value={String(filters.specialty ?? "")}
                        onChange={(specialty) => handleFilter({ specialty })}
                        options={[
                            { value: "", label: t("All", "সব") },
                            ...specialties.map((specialty) => ({
                                value: String(specialty.id),
                                label: specialty.name,
                            })),
                        ]}
                    />
                </div>

                <div className="relative overflow-x-auto shadow-md sm:rounded-lg">
                    <div className="inline-block min-w-full">
                        <Table
                            items={doctors.data}
                            columns={columns}
                            renderActions={(item) => (
                                <MoreDropdown
                                    doctor={item.doctor}
                                    canManage={canManage}
                                    canEdit={canEdit}
                                    canDelete={canDelete}
                                    onEdit={() => handleEdit(item)}
                                    onDelete={() => handleDelete(item)}
                                />
                            )}
                            emptyMessage="No Doctor found."
                        />
                        <div className="mt-4">
                            <Pagination items={doctors} />
                        </div>
                    </div>
                </div>

                <ConfirmDialog
                    title="Delete Doctor"
                    message={`Are you sure you want to delete this <b>${doctor?.name}</b>?`}
                    onConfirm={handleConfirm}
                    onCancel={handleCancel}
                    isOpen={showConfirm}
                />
            </div>
        </AppLayout>
    );
}
