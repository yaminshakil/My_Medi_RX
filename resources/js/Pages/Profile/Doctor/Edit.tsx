import { ConfirmDialog } from "@/Components/ConfirmDialog";
import SignaturePanel from "@/Components/doctor/signature-panel";
import AppLayout from "@/Layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { Button } from "@/Components/ui/button";
import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import { BriefcaseMedical, GraduationCap } from "lucide-react";
import { useEffect, useState } from "react";
import { ToastContainer, toast } from "react-toastify";
import From from "./Form";
import { useText } from "@/lib/bilingual";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Edit Profile", href: "/doctor/profile" },
];

type DoctorForm = {
    profile_image?: File | null;
    phone?: string;
    gender?: string;
    dob?: string;
    specialization?: string;
    working_institute: string;
    designation?: string;
    qualification?: string;
    registration_no: string;
    experience_years?: number | "";
    bio?: string;
    active: boolean;
};

export default function Edit() {
    const { t } = useText();
    const { doctor, specialties, flash, signature } = usePage().props;
    const [showConfirm, setShowConfirm] = useState(false);

    const selectedSpecialties =
        doctor?.user?.specialties?.map((s) => s.id) || [];

    const { data, setData, post, errors, processing } = useForm<DoctorForm>({
        phone: doctor.phone || "",
        gender: doctor.gender || "",
        dob: doctor.dob || "",
        specialization: doctor.specialization || "",
        working_institute: doctor.working_institute || "",
        designation: doctor.designation || "",
        qualification: doctor.qualification || "",
        registration_no: doctor.registration_no || "",
        experience_years: doctor.experience_years || "",
        bio: doctor.bio || "",
        social: doctor.social || { facebook: "", linkedin: "", twitter: "" },
        profile_image: null,
        active: Boolean(doctor.active),
        specialization_ids: selectedSpecialties, // pre-fill selected specialties
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route("doctor.profile.update"));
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
        router.delete(route("doctors.destroy", doctor), {
            preserveScroll: true,
            onSuccess: () => {
                setShowConfirm(false);
            },
        });
    };

    const handleCancel = () => {
        setShowConfirm(false);
    };
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Edit Profile", "প্রোফাইল সম্পাদনা")} />
            <ToastContainer />
            <div className="flex h-full flex-1 flex-col items-center gap-4 overflow-x-auto rounded-xl p-4">
                <From
                    data={data}
                    setData={setData}
                    errors={errors}
                    handleSubmit={handleSubmit}
                    processing={processing}
                    initialImage={doctor?.user?.profile_image_url}
                    setShowConfirm={setShowConfirm}
                    is_delete={true}
                    submitTitle="Update"
                    specialties={specialties}
                />
                <SignaturePanel signature={signature} />
                <div className="flex w-full flex-wrap justify-center gap-3">
                    <Button variant="outline" asChild>
                        <Link href={route("doctor.educations.index")}>
                            <GraduationCap
                                className="size-4"
                                aria-hidden="true"
                            />
                            {t("Degrees and training", "ডিগ্রি ও প্রশিক্ষণ")}
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={route("doctor.experiences.index")}>
                            <BriefcaseMedical
                                className="size-4"
                                aria-hidden="true"
                            />
                            {t("Work experience", "কাজের অভিজ্ঞতা")}
                        </Link>
                    </Button>
                </div>
            </div>
            <ConfirmDialog
                title={t("Delete Profile", "প্রোফাইল মুছুন")}
                message={t(
                    "Are you sure you want to delete Your Profile?",
                    "আপনার প্রোফাইল মুছতে চান?",
                )}
                onConfirm={handleConfirm}
                onCancel={handleCancel}
                isOpen={showConfirm}
            />
        </AppLayout>
    );
}
