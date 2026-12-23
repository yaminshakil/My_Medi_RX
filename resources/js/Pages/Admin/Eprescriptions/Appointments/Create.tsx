import AppointmentCalendar from "@/Components/Appointments/AppointmentCalendar";
import AvailableTimeSlot from "@/Components/Appointments/AvailableTimeSlot";
import BookingErrors from "@/Components/Appointments/BookingErrors";
import ConfirmBtn from "@/Components/Appointments/ConfirmBtn";
import PatientSearchSelect from "@/Components/Appointments/PatientSearchSelect";
import SelectChamber from "@/Components/Appointments/SelectChamber";
import AppLayout from "@/Layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { Head, useForm } from "@inertiajs/react";
import { useState } from "react";
import { useText } from "@/lib/bilingual";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Book Appointment", href: "/appointments" },
];

export default function Create(props) {
    const { t } = useText();
    const [selectedChamber, setSelectedChamber] = useState(null);

    const { data, setData, post, errors, processing } = useForm({
        doctor_id: props.doctor.id,
        patient_id: props.patient_id,
        chamber_id: null,
        appointment_date: "",
        appointment_time: "",
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route("appointments.store"), {
            onSuccess: () => console.log("Appointment booked!"),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Book Appointment", "অ্যাপয়েন্টমেন্ট নিন")} />
            <div className="mx-auto w-full max-w-6xl p-4 xl:w-2/3">
                <h2 className="mb-6 text-2xl font-bold">
                    {t("Book Appointment with", "অ্যাপয়েন্টমেন্ট:")}{" "}
                    {props.doctor.name}
                </h2>

                {/* Chamber Selection */}
                <SelectChamber
                    data={data}
                    setData={setData}
                    chambers={props.doctor.chambers}
                    selectedChamber={selectedChamber}
                    setSelectedChamber={setSelectedChamber}
                />

                {/* Calendar */}
                {selectedChamber && (
                    <div className="mb-6 grid grid-cols-1 items-start gap-6 rounded-xl bg-white p-4 shadow lg:grid-cols-2">
                        <AppointmentCalendar
                            data={data}
                            setData={setData}
                            selectedChamber={selectedChamber}
                        />

                        <div className="w-full">
                            {props.patient_id == null && (
                                <PatientSearchSelect
                                    patients={props.patients}
                                    data={data}
                                    setData={setData}
                                    errors={errors}
                                />
                            )}
                        </div>
                    </div>
                )}

                {/* Time Slots */}
                {data.appointment_date && selectedChamber && (
                    <AvailableTimeSlot
                        data={data}
                        setData={setData}
                        selectedChamber={selectedChamber}
                    />
                )}

                {/* Submit */}
                <BookingErrors errors={errors} />
                {data.appointment_time && (
                    <ConfirmBtn
                        handleSubmit={handleSubmit}
                        processing={processing}
                    />
                )}
            </div>
        </AppLayout>
    );
}
